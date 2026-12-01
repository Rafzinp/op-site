<?php
namespace Oslo\Security;

use Oslo\Data\Admins;
use Oslo\Http\App;

final class AdminAuth
{
    public const MIN_PASSWORD = 12;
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
        $this->app->session->regenerate();
        $this->app->session->set('admin_id', (int) $user['id']);
        // a password change elsewhere ends this session
        $this->app->session->set('admin_stamp', hash('sha256', $user['password_hash']));
        return true;
    }

    public function user(): ?array
    {
        $id = $this->app->session->get('admin_id');
        if (!is_int($id)) {
            return null;
        }
        $user = (new Admins($this->app->db))->find($id);
        if (!$user || !$user['active']) {
            return null;
        }
        $stamp = $this->app->session->get('admin_stamp');
        return $stamp === null || hash_equals(hash('sha256', $user['password_hash']), $stamp) ? $user : null;
    }

    public function logout(): void
    {
        $this->app->session->remove('admin_id');
        $this->app->session->remove('admin_stamp');
        $this->app->session->regenerate();
    }
}
