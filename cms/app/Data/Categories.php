<?php
namespace Oslo\Data;

use Oslo\Db;
use PDO;

final class Categories
{
    public function __construct(private PDO $db) {}

    public function all(): array
    {
        return $this->db->query('SELECT c.*, (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id) AS products FROM categories c ORDER BY c.sort, c.name')->fetchAll();
    }

    public function find(int $id): ?array
    {
        return Db::run($this->db, 'SELECT * FROM categories WHERE id = ?', [$id])->fetch() ?: null;
    }

    public function save(?int $id, array $data): int
    {
        if ($id === null) {
            Db::run($this->db, 'INSERT INTO categories (slug, name, image_path, sort) VALUES (?, ?, ?, ?)',
                [Slug::unique($this->db, 'categories', $data['name']), $data['name'], $data['image_path'], $data['sort']]);
            return (int) $this->db->lastInsertId();
        }
        Db::run($this->db, 'UPDATE categories SET name = ?, image_path = ?, sort = ? WHERE id = ?', [$data['name'], $data['image_path'], $data['sort'], $id]);
        return $id;
    }

    public function delete(int $id): void
    {
        if (Db::run($this->db, 'SELECT 1 FROM products WHERE category_id = ? LIMIT 1', [$id])->fetchColumn()) {
            throw new \DomainException('Move its products to another category first.');
        }
        Db::run($this->db, 'DELETE FROM categories WHERE id = ?', [$id]);
    }
}
