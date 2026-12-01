<?php
namespace Oslo\Security;

/** PHP sessions, started only when something reads or writes them. */
final class NativeSession implements Session
{
    private const LIFETIME = 4 * 3600;

    public function __construct(private bool $secure = true, private ?string $savePath = null) {}

    private function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        ini_set('session.use_strict_mode', '1');
        // long enough to fill in a form; a private folder so other sites on a shared host cannot clear it sooner
        ini_set('session.gc_maxlifetime', (string) self::LIFETIME);
        if ($this->savePath !== null) {
            if (!is_dir($this->savePath)) {
                mkdir($this->savePath, 0700, true);
            }
            session_save_path($this->savePath);
            ini_set('session.gc_probability', '1');
            ini_set('session.gc_divisor', '100');
        }
        session_name('oslo_session');
        session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $this->secure, 'httponly' => true, 'samesite' => 'Lax']);
        session_start();
    }

    public function get(string $key): mixed { $this->start(); return $_SESSION[$key] ?? null; }
    public function set(string $key, mixed $value): void { $this->start(); $_SESSION[$key] = $value; }
    public function remove(string $key): void { $this->start(); unset($_SESSION[$key]); }
    public function regenerate(): void { $this->start(); session_regenerate_id(true); }
    public function id(): string { $this->start(); return session_id(); }
}
