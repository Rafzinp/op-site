<?php
namespace Oslo\Data;

use Oslo\Db;
use PDO;

/** Old address -> new address, plus a log of addresses that were asked for and not found. */
final class Redirects
{
    public const CODES = [301 => '301 · Moved permanently (best for SEO)', 302 => '302 · Temporary'];
    private const MISS_LIMIT = 2000;

    public function __construct(private PDO $db) {}

    public static function normalize(string $path): string
    {
        $path = trim($path);
        $path = '/' . ltrim($path, '/');
        return rtrim($path, '/') ?: '/';
    }

    public function find(string $path): ?array
    {
        if (strlen($path) > 190) {
            return null;
        }
        return Db::run($this->db, 'SELECT * FROM redirects WHERE from_path = ?', [self::normalize($path)])->fetch() ?: null;
    }

    public function hit(int $id): void
    {
        Db::run($this->db, 'UPDATE redirects SET hits = hits + 1 WHERE id = ?', [$id]);
    }

    public function all(): array
    {
        return $this->db->query('SELECT * FROM redirects ORDER BY created_at DESC, id DESC')->fetchAll();
    }

    /** @return array<string,string> field => message */
    public function validate(string $from, string $to, int $code): array
    {
        $errors = [];
        if (!preg_match('#^/[^\s?\#\\\\]*$#', $from) || str_starts_with($from, '//') || strlen($from) > 190) {
            $errors['from'] = 'Use only the path, for example /old-page (no https://, no ? and no #).';
        } elseif (self::normalize($from) === '/') {
            $errors['from'] = 'The home page cannot be redirected.';
        } elseif (self::normalize($from) === '/admin' || str_starts_with(self::normalize($from), '/admin/')) {
            $errors['from'] = 'Admin addresses cannot be redirected.';
        } elseif ($this->find($from)) {
            $errors['from'] = 'A redirect from this address already exists.';
        }
        if (!preg_match('#^(/(?![/\\\\])[^\s\\\\]*|https://[^\s\\\\]+)$#', $to) || strlen($to) > 500) {
            $errors['to'] = 'Use a path such as /products.html, or a full https:// address.';
        } elseif (!$errors && str_starts_with($to, '/')) {
            $target = self::normalize((string) parse_url($to, PHP_URL_PATH));
            if ($target === self::normalize($from)) {
                $errors['to'] = 'The new address is the same as the old one.';
            } elseif (($next = $this->find($target)) && self::normalize((string) parse_url($next['to_url'], PHP_URL_PATH)) === self::normalize($from) && str_starts_with($next['to_url'], '/')) {
                $errors['to'] = 'That would send visitors in a circle.';
            }
        }
        if (!isset(self::CODES[$code])) {
            $errors['code'] = 'Choose a type.';
        }
        return $errors;
    }

    public function add(string $from, string $to, int $code): void
    {
        $from = self::normalize($from);
        Db::run($this->db, 'INSERT INTO redirects (from_path, to_url, code) VALUES (?, ?, ?)', [$from, $to, $code]);
        $this->dismiss($from);
    }

    /** An address was renamed: the old one redirects to the new one, and the search text saved for it moves along. */
    public function addressMoved(string $oldPath, string $newPath): void
    {
        if ($oldPath === '' || $oldPath === $newPath) {
            return;
        }
        // a redirect that would now point at itself goes away
        if ($existing = $this->find($newPath)) {
            $this->delete((int) $existing['id']);
        }
        if (!$this->find($oldPath)) {
            $this->add($oldPath, $newPath, 301);
        }
        Db::run($this->db, 'DELETE FROM seo_meta WHERE path = ?', [$newPath]);
        Db::run($this->db, 'UPDATE seo_meta SET path = ? WHERE path = ?', [$newPath, $oldPath]);
    }

    public function delete(int $id): void
    {
        Db::run($this->db, 'DELETE FROM redirects WHERE id = ?', [$id]);
    }

    /** Remembers an address that returned "not found". The table stops growing at a fixed size so scanners cannot fill it. */
    public function miss(string $path): void
    {
        $path = self::normalize($path);
        if (strlen($path) > 190) {
            return;
        }
        $updated = Db::run($this->db, 'UPDATE not_found SET hits = hits + 1, last_seen = UTC_TIMESTAMP() WHERE path = ?', [$path])->rowCount();
        if ($updated === 0 && (int) $this->db->query('SELECT COUNT(*) FROM not_found')->fetchColumn() < self::MISS_LIMIT) {
            Db::run($this->db, 'INSERT IGNORE INTO not_found (path, hits, last_seen) VALUES (?, 1, UTC_TIMESTAMP())', [$path]);
        }
    }

    public function misses(): array
    {
        return $this->db->query('SELECT path, hits, last_seen FROM not_found ORDER BY hits DESC, last_seen DESC LIMIT 200')->fetchAll();
    }

    public function missCount(): int
    {
        return (int) $this->db->query('SELECT COUNT(*) FROM not_found')->fetchColumn();
    }

    public function dismiss(string $path): void
    {
        Db::run($this->db, 'DELETE FROM not_found WHERE path = ?', [self::normalize($path)]);
    }
}
