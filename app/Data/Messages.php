<?php
namespace Oslo\Data;

use Oslo\Db;
use PDO;

final class Messages
{
    public const TOPICS = ['Custom printing', 'Bulk pricing', 'Delivery', 'Something else'];

    public function __construct(private PDO $db) {}

    public function exists(string $submissionKey): bool
    {
        return (bool) Db::run($this->db, 'SELECT 1 FROM contact_messages WHERE submission_key = ?', [$submissionKey])->fetchColumn();
    }

    public function insert(array $data): int
    {
        Db::run($this->db, 'INSERT INTO contact_messages (submission_key, name, email, company, topic, message) VALUES (?, ?, ?, ?, ?, ?)',
            [$data['submission_key'], $data['name'], $data['email'], $data['company'], $data['topic'], $data['message']]);
        return (int) $this->db->lastInsertId();
    }

    public function find(int $id): ?array
    {
        return Db::run($this->db, 'SELECT * FROM contact_messages WHERE id = ?', [$id])->fetch() ?: null;
    }

    public function list(bool $unreadOnly, string $q): array
    {
        $like = '%' . addcslashes($q, '\\%_') . '%';
        return Db::run($this->db, 'SELECT * FROM contact_messages WHERE (name LIKE ? OR email LIKE ? OR company LIKE ? OR message LIKE ?)'
            . ($unreadOnly ? ' AND read_at IS NULL' : '') . ' ORDER BY id DESC LIMIT 500', [$like, $like, $like, $like])->fetchAll();
    }

    public function unreadCount(): int
    {
        return (int) $this->db->query('SELECT COUNT(*) FROM contact_messages WHERE read_at IS NULL')->fetchColumn();
    }

    public function markRead(int $id, bool $read): void
    {
        Db::run($this->db, 'UPDATE contact_messages SET read_at = ' . ($read ? 'COALESCE(read_at, UTC_TIMESTAMP())' : 'NULL') . ' WHERE id = ?', [$id]);
    }

    public function delete(int $id): void
    {
        Db::run($this->db, 'DELETE FROM contact_messages WHERE id = ?', [$id]);
    }
}
