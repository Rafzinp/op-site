<?php
namespace Oslo\Data;

use Oslo\Db;
use PDO;

/** The two simple name lists used by product filters. */
final class Lookups
{
    public const TABLES = ['materials' => 'Material', 'types' => 'Type'];

    public function __construct(private PDO $db) {}

    private static function table(string $table): string
    {
        if (!isset(self::TABLES[$table])) {
            throw new \InvalidArgumentException('Unknown list.');
        }
        return $table;
    }

    public function all(string $table): array
    {
        return $this->db->query('SELECT id, name FROM ' . self::table($table) . ' ORDER BY sort, name')->fetchAll();
    }

    /** Returns the existing id when the name is already there. */
    public function add(string $table, string $name): int
    {
        $table = self::table($table);
        $id = Db::run($this->db, "SELECT id FROM $table WHERE name = ?", [$name])->fetchColumn();
        if ($id !== false) {
            return (int) $id;
        }
        Db::run($this->db, "INSERT INTO $table (name) VALUES (?)", [$name]);
        return (int) $this->db->lastInsertId();
    }

    public function delete(string $table, int $id): void
    {
        $table = self::table($table);
        if ($table === 'materials' && Db::run($this->db, 'SELECT 1 FROM products WHERE material_id = ? LIMIT 1', [$id])->fetchColumn()) {
            throw new \DomainException('That material is used by a product.');
        }
        Db::run($this->db, "DELETE FROM $table WHERE id = ?", [$id]);
    }
}
