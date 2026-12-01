<?php
namespace Oslo\Data;

use Oslo\Db;
use PDO;

final class Admins
{
    public function __construct(private PDO $db) {}

    public static function normalize(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    public function byEmail(string $email): ?array
    {
        return Db::run($this->db, 'SELECT * FROM admin_users WHERE email = ?', [self::normalize($email)])->fetch() ?: null;
    }

    public function find(int $id): ?array
    {
        return Db::run($this->db, 'SELECT * FROM admin_users WHERE id = ?', [$id])->fetch() ?: null;
    }

    public function all(): array
    {
        return $this->db->query('SELECT id, name, email, active, password_hash <> \'\' AS has_password FROM admin_users ORDER BY name, id')->fetchAll();
    }

    public function count(): int
    {
        return (int) $this->db->query('SELECT COUNT(*) FROM admin_users')->fetchColumn();
    }

    public function create(string $name, string $email, string $password = ''): int
    {
        Db::run($this->db, 'INSERT INTO admin_users (name, email, password_hash) VALUES (?, ?, ?)',
            [$name, self::normalize($email), $password === '' ? '' : password_hash($password, PASSWORD_DEFAULT)]);
        return (int) $this->db->lastInsertId();
    }

    public function setPassword(int $id, string $password): void
    {
        Db::run($this->db, 'UPDATE admin_users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $id]);
    }

    public function setActive(int $id, bool $active): void
    {
        Db::run($this->db, 'UPDATE admin_users SET active = ? WHERE id = ?', [(int) $active, $id]);
    }
}
