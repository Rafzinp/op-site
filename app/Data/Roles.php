<?php
namespace Oslo\Data;

use Oslo\Db;
use Oslo\Security\Permissions;
use PDO;

/** Roles and what each may do. Administrator is built in and always has everything. */
final class Roles
{
    public function __construct(private PDO $db) {}

    /** @return list<array{id: int, name: string, is_admin: bool, users: int, caps: list<string>}> administrators first */
    public function all(): array
    {
        $caps = [];
        foreach ($this->db->query('SELECT role_id, capability FROM role_capabilities')->fetchAll() as $row) {
            $caps[(int) $row['role_id']][] = $row['capability'];
        }
        $rows = $this->db->query('SELECT r.id, r.name, r.is_admin, (SELECT COUNT(*) FROM admin_users a WHERE a.role_id = r.id) AS users FROM roles r ORDER BY r.is_admin DESC, r.name')->fetchAll();
        return array_map(static fn (array $r): array => ['id' => (int) $r['id'], 'name' => $r['name'], 'is_admin' => (bool) $r['is_admin'], 'users' => (int) $r['users'], 'caps' => $caps[(int) $r['id']] ?? []], $rows);
    }

    public function find(int $id): ?array
    {
        foreach ($this->all() as $role) {
            if ($role['id'] === $id) {
                return $role;
            }
        }
        return null;
    }

    public function nameProblem(string $name, ?int $exceptId): ?string
    {
        if ($name === '' || mb_strlen($name) > 40) {
            return 'Enter a name of up to 40 characters.';
        }
        if (Db::run($this->db, 'SELECT 1 FROM roles WHERE name = ? AND id <> ?', [$name, $exceptId ?? 0])->fetchColumn()) {
            return 'Another role already has this name.';
        }
        return null;
    }

    public function create(string $name): int
    {
        Db::run($this->db, 'INSERT INTO roles (name, is_admin) VALUES (?, 0)', [$name]);
        return (int) $this->db->lastInsertId();
    }

    /** @param list<string> $caps only known capabilities are kept */
    public function save(int $id, string $name, array $caps): void
    {
        $caps = array_values(array_intersect(array_unique($caps), array_keys(Permissions::CAPABILITIES)));
        $own = !$this->db->inTransaction();
        $own && $this->db->beginTransaction();
        try {
            Db::run($this->db, 'UPDATE roles SET name = ? WHERE id = ? AND is_admin = 0', [$name, $id]);
            Db::run($this->db, 'DELETE FROM role_capabilities WHERE role_id = ?', [$id]);
            foreach ($caps as $cap) {
                Db::run($this->db, 'INSERT INTO role_capabilities (role_id, capability) VALUES (?, ?)', [$id, $cap]);
            }
            $own && $this->db->commit();
        } catch (\Throwable $e) {
            $own && $this->db->rollBack();
            throw $e;
        }
    }

    /** @return string|null why it cannot be deleted, or null when it was */
    public function delete(int $id): ?string
    {
        $role = $this->find($id);
        if (!$role) {
            return 'That role does not exist.';
        }
        if ($role['is_admin']) {
            return 'The Administrator role cannot be deleted.';
        }
        if ($role['users'] > 0) {
            return 'People still have this role. Give them another role first.';
        }
        Db::run($this->db, 'DELETE FROM roles WHERE id = ?', [$id]);
        return null;
    }
}
