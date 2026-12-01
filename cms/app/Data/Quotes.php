<?php
namespace Oslo\Data;

use Oslo\Db;
use PDO;

final class Quotes
{
    public const STATUSES = ['Pending', 'Quoted', 'Approved', 'Delivered'];

    public function __construct(private PDO $db) {}

    public function referenceFor(string $submissionKey): ?string
    {
        return Db::run($this->db, 'SELECT reference FROM quote_requests WHERE submission_key = ?', [$submissionKey])->fetchColumn() ?: null;
    }

    /** Call inside a transaction. @return array{0: int, 1: string} id and reference */
    public function insert(array $request, array $items): array
    {
        $columns = array_keys($request);
        Db::run($this->db, 'INSERT INTO quote_requests (' . implode(', ', $columns) . ') VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')', array_values($request));
        $id = (int) $this->db->lastInsertId();
        $reference = 'OP-' . (10000 + $id);
        Db::run($this->db, 'UPDATE quote_requests SET reference = ? WHERE id = ?', [$reference, $id]);
        foreach ($items as $item) {
            Db::run($this->db, 'INSERT INTO quote_items (request_id, product_id, name, size, lid, quantity, unit_price) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$id, $item['product_id'], $item['name'], $item['size'], $item['option'], $item['quantity'], $item['unit_price']]);
        }
        return [$id, $reference];
    }

    public function find(int $id): ?array
    {
        $quote = Db::run($this->db, 'SELECT * FROM quote_requests WHERE id = ?', [$id])->fetch();
        if (!$quote) {
            return null;
        }
        $quote['items'] = Db::run($this->db, 'SELECT product_id, name, size, lid, quantity, unit_price FROM quote_items WHERE request_id = ? ORDER BY id', [$id])->fetchAll();
        return $quote;
    }

    public function list(?string $status, string $q): array
    {
        $like = '%' . addcslashes($q, '\\%_') . '%';
        $sql = 'SELECT * FROM quote_requests WHERE (reference LIKE ? OR name LIKE ? OR company LIKE ? OR email LIKE ?)';
        $params = [$like, $like, $like, $like];
        if (in_array($status, self::STATUSES, true)) {
            $sql .= ' AND status = ?';
            $params[] = $status;
        }
        return Db::run($this->db, "$sql ORDER BY id DESC LIMIT 500", $params)->fetchAll();
    }

    public function countByStatus(string $status): int
    {
        return (int) Db::run($this->db, 'SELECT COUNT(*) FROM quote_requests WHERE status = ?', [$status])->fetchColumn();
    }

    public function setStatus(int $id, string $status): void
    {
        if (!in_array($status, self::STATUSES, true)) {
            throw new \InvalidArgumentException('Unknown status.');
        }
        Db::run($this->db, 'UPDATE quote_requests SET status = ? WHERE id = ?', [$status, $id]);
    }

    public function setQuotedTotal(int $id, ?float $total): void
    {
        Db::run($this->db, 'UPDATE quote_requests SET quoted_total = ? WHERE id = ?', [$total, $id]);
    }

    public function delete(int $id): void
    {
        Db::run($this->db, 'DELETE FROM quote_requests WHERE id = ?', [$id]);
    }
}
