<?php
namespace Oslo\Security;

/** PHP sessions. Started only to store something, or to read a session the browser already has. */
final class NativeSession implements Session
{
    // longer than the admin's own limits, which are enforced in AdminAuth
    private const LIFETIME = 4 * 3600;

    public function __construct(private bool $secure = true, private ?string $savePath = null) {}

    /** The __Host- prefix makes browsers refuse the cookie unless it is Secure, host-only and for the whole site. */
    private function name(): string
    {
        return $this->secure ? '__Host-oslo' : 'oslo_session';
    }

    private function active(): bool
    {
        return session_status() === PHP_SESSION_ACTIVE;
    }

    private function start(): void
    {
        if ($this->active()) {
            return;
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.gc_maxlifetime', (string) self::LIFETIME);
        if ($this->savePath !== null) {
            // a private folder, so other sites on a shared host cannot clear or read these sessions
            if (!is_dir($this->savePath)) {
                mkdir($this->savePath, 0700, true);
            }
            session_save_path($this->savePath);
            ini_set('session.gc_probability', '1');
            ini_set('session.gc_divisor', '100');
        }
        session_name($this->name());
        session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'domain' => '', 'secure' => $this->secure, 'httponly' => true, 'samesite' => 'Lax']);
        session_start();
    }

    private function exists(): bool
    {
        return $this->active() || isset($_COOKIE[$this->name()]);
    }

    public function get(string $key): mixed
    {
        if (!$this->exists()) {
            return null;
        }
        $this->start();
        return $_SESSION[$key] ?? null;
    }

    public function set(string $key, mixed $value): void { $this->start(); $_SESSION[$key] = $value; }

    public function remove(string $key): void
    {
        if ($this->exists()) {
            $this->start();
            unset($_SESSION[$key]);
        }
    }

    public function regenerate(): void { $this->start(); session_regenerate_id(true); }

    public function destroy(): void
    {
        if (!$this->exists()) {
            return;
        }
        $this->start();
        $_SESSION = [];
        setcookie($this->name(), '', ['expires' => 1, 'path' => '/', 'secure' => $this->secure, 'httponly' => true, 'samesite' => 'Lax']);
        unset($_COOKIE[$this->name()]);
        session_destroy();
        session_id('');
    }

    public function id(): string { $this->start(); return session_id(); }
}
