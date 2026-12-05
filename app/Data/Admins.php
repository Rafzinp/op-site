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

    /** The admin with the role and the capabilities it gives. */
    public function find(int $id): ?array
    {
        $user = Db::run($this->db, 'SELECT a.*, r.name AS role_name, r.is_admin FROM admin_users a JOIN roles r ON r.id = a.role_id WHERE a.id = ?', [$id])->fetch();
        if (!$user) {
            return null;
        }
        $user['is_admin'] = (bool) $user['is_admin'];
        $user['caps'] = Db::run($this->db, 'SELECT capability FROM role_capabilities WHERE role_id = ?', [$user['role_id']])->fetchAll(PDO::FETCH_COLUMN);
        return $user;
    }

    /** @return list<array<string,mixed>> */
    public function all(int $roleId = 0): array
    {
        return Db::run($this->db, 'SELECT a.id, a.name, a.email, a.active, a.password_hash <> \'\' AS has_password, a.role_id, r.name AS role_name, r.is_admin, a.last_login_at
            FROM admin_users a JOIN roles r ON r.id = a.role_id' . ($roleId > 0 ? ' WHERE a.role_id = ?' : '') . ' ORDER BY a.name, a.id', $roleId > 0 ? [$roleId] : [])->fetchAll();
    }

    public function activeAdministrators(): int
    {
        return (int) $this->db->query('SELECT COUNT(*) FROM admin_users a JOIN roles r ON r.id = a.role_id WHERE r.is_admin = 1 AND a.active = 1')->fetchColumn();
    }

    public function setRole(int $id, int $roleId): void
    {
        Db::run($this->db, 'UPDATE admin_users SET role_id = ?, session_version = session_version + 1 WHERE id = ?', [$roleId, $id]);
    }

    public function touchLogin(int $id): void
    {
        Db::run($this->db, 'UPDATE admin_users SET last_login_at = UTC_TIMESTAMP() WHERE id = ?', [$id]);
    }

    public function count(): int
    {
        return (int) $this->db->query('SELECT COUNT(*) FROM admin_users')->fetchColumn();
    }

    public function create(string $name, string $email, string $password = '', int $roleId = 1): int
    {
        Db::run($this->db, 'INSERT INTO admin_users (name, email, password_hash, role_id) VALUES (?, ?, ?, ?)',
            [$name, self::normalize($email), $password === '' ? '' : password_hash($password, PASSWORD_DEFAULT), $roleId]);
        return (int) $this->db->lastInsertId();
    }

    public function setPassword(int $id, string $password): void
    {
        Db::run($this->db, 'UPDATE admin_users SET password_hash = ?, session_version = session_version + 1 WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $id]);
    }

    public function setActive(int $id, bool $active): void
    {
        // disabling also ends every session, so enabling again does not revive an old one
        Db::run($this->db, 'UPDATE admin_users SET active = ?, session_version = session_version + ? WHERE id = ?', [(int) $active, (int) !$active, $id]);
    }

    /** Ends every session of this user. */
    public function bumpVersion(int $id): void
    {
        Db::run($this->db, 'UPDATE admin_users SET session_version = session_version + 1 WHERE id = ?', [$id]);
    }
}
