<?php
namespace Oslo\Security;

use Oslo\Data\Admins;
use Oslo\Http\App;

final class AdminAuth
{
    public const MIN_PASSWORD = 12;
    public const IDLE_SECONDS = 3600;
    public const MAX_SECONDS = 12 * 3600;
    private const KEYS = ['admin_id', 'admin_version', 'admin_started', 'admin_seen'];
    // verified against when the address is unknown, so both cases take about as long
    private const DUMMY_HASH = '$2y$12$Utec50OEw/GBd5nrWoEIOeUAISrdopwWGlBDjGpauuSBKd.Y9AyBG';

    public function __construct(private App $app) {}

    public function attempt(string $email, string $password, string $ip): bool
    {
        $email = Admins::normalize($email);
        $limiter = new RateLimiter($this->app->db);
        $key = $email . '|' . $ip;
        if (!$limiter->hit('admin-login', $key, 5, 900)) {
            return false;
        }
        $user = (new Admins($this->app->db))->byEmail($email);
        $hash = $user && $user['password_hash'] !== '' ? $user['password_hash'] : self::DUMMY_HASH;
        if (!password_verify($password, $hash) || !$user || !$user['active']) {
            return false;
        }
        $limiter->clear('admin-login', $key);
        (new Admins($this->app->db))->touchLogin((int) $user['id']);
        $this->establish($user);
        return true;
    }

    /** Signs this session in as $user, under a new session ID. The 12-hour limit counts from this sign-in. */
    public function establish(array $user): void
    {
        $session = $this->app->session;
        $session->regenerate();
        $session->set('admin_id', (int) $user['id']);
        $session->set('admin_version', (int) $user['session_version']);
        $session->set('admin_started', $this->app->time());
        $session->set('admin_seen', $this->app->time());
    }

    /** New session ID and version for someone already signed in. The 12-hour limit is NOT restarted. */
    public function renew(array $user): void
    {
        $started = (int) $this->app->session->get('admin_started');
        $this->establish($user);
        $this->app->session->set('admin_started', $started);
    }

    /** The signed-in admin, or null. Each use restarts the idle clock. */
    public function user(): ?array
    {
        $session = $this->app->session;
        $id = $session->get('admin_id');
        if (!is_int($id)) {
            return null;
        }
        $now = $this->app->time();
        if ($now - (int) $session->get('admin_seen') > self::IDLE_SECONDS) {
            return $this->end('You were signed out after being inactive. Sign in again.');
        }
        if ($now - (int) $session->get('admin_started') > self::MAX_SECONDS) {
            return $this->end('Please sign in again. Sessions end after 12 hours.');
        }
        $user = (new Admins($this->app->db))->find($id);
        // the version changes when the password changes, the account is disabled, or "sign out other devices" is used
        if (!$user || !$user['active'] || $session->get('admin_version') !== (int) $user['session_version']) {
            return $this->end('You were signed out. Sign in again.');
        }
        $session->set('admin_seen', $now);
        return $user;
    }

    private function end(string $notice): null
    {
        foreach (self::KEYS as $key) {
            $this->app->session->remove($key);
        }
        $this->app->session->regenerate();
        $this->app->session->set('flash', $notice);
        return null;
    }

    public function logout(): void
    {
        $this->app->session->destroy();
    }
}
