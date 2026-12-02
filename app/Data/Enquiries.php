<?php
namespace Oslo\Data;

use Oslo\Db;
use PDO;

/** Quote requests and contact messages as one list, with a shared state: new, read, replied or archived. */
final class Enquiries
{
    public const PER_PAGE = 20;
    public const STATES = ['all' => 'All', 'new' => 'New', 'read' => 'Read', 'replied' => 'Replied', 'archived' => 'Archived'];
    public const KINDS = ['quote' => 'Quote request', 'message' => 'Contact message'];
    private const UNION = "SELECT 'quote' AS kind, id, reference AS ref, name, COALESCE(email, '') AS email, phone, created_at,
            CASE WHEN archived_at IS NOT NULL THEN 'archived' WHEN status = 'Pending' THEN 'new' ELSE 'replied' END AS state, status AS detail, estimate_qar AS amount FROM quote_requests
        UNION ALL
        SELECT 'message', id, NULL, name, email, '', created_at,
            CASE WHEN archived_at IS NOT NULL THEN 'archived' WHEN replied_at IS NOT NULL THEN 'replied' WHEN read_at IS NOT NULL THEN 'read' ELSE 'new' END, topic, NULL FROM contact_messages";

    public function __construct(private PDO $db) {}

    private static function where(string $state, string $kind, string $q): array
    {
        $where = ['1 = 1'];
        $params = [];
        if (isset(self::STATES[$state]) && $state !== 'all') {
            $where[] = 'e.state = ?';
            $params[] = $state;
        }
        if (isset(self::KINDS[$kind])) {
            $where[] = 'e.kind = ?';
            $params[] = $kind;
        }
        if ($q !== '') {
            $like = '%' . addcslashes($q, '\\%_') . '%';
            $where[] = '(e.name LIKE ? OR e.email LIKE ? OR e.ref LIKE ? OR e.phone LIKE ?)';
            array_push($params, $like, $like, $like, $like);
        }
        return [implode(' AND ', $where), $params];
    }

    /** @return array<string,int> counts for the state tabs, for the chosen type and search */
    public function counts(string $kind, string $q): array
    {
        [$where, $params] = self::where('all', $kind, $q);
        $rows = Db::run($this->db, 'SELECT e.state, COUNT(*) AS n FROM (' . self::UNION . ") e WHERE $where GROUP BY e.state", $params)->fetchAll(PDO::FETCH_KEY_PAIR);
        $counts = ['all' => array_sum($rows)];
        foreach (array_keys(self::STATES) as $state) {
            if ($state !== 'all') {
                $counts[$state] = (int) ($rows[$state] ?? 0);
            }
        }
        return $counts;
    }

    /** @return array{rows: array, total: int, pages: int, page: int} */
    public function page(string $state, string $kind, string $q, int $page): array
    {
        [$where, $params] = self::where($state, $kind, $q);
        $from = ' FROM (' . self::UNION . ") e WHERE $where";
        $total = (int) Db::run($this->db, 'SELECT COUNT(*)' . $from, $params)->fetchColumn();
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($pages, max(1, $page));
        $rows = Db::run($this->db, 'SELECT e.*' . $from . ' ORDER BY e.created_at DESC, e.id DESC LIMIT ' . self::PER_PAGE . ' OFFSET ' . (($page - 1) * self::PER_PAGE), $params)->fetchAll();
        return ['rows' => $rows, 'total' => $total, 'pages' => $pages, 'page' => $page];
    }

    /** Everything that matches, for the CSV file. */
    public function all(string $state, string $kind, string $q): array
    {
        [$where, $params] = self::where($state, $kind, $q);
        return Db::run($this->db, 'SELECT e.* FROM (' . self::UNION . ") e WHERE $where ORDER BY e.created_at DESC, e.id DESC LIMIT 5000", $params)->fetchAll();
    }

    public function archive(string $kind, int $id, bool $archived): bool
    {
        $table = $kind === 'quote' ? 'quote_requests' : ($kind === 'message' ? 'contact_messages' : null);
        if ($table === null) {
            return false;
        }
        Db::run($this->db, "UPDATE $table SET archived_at = " . ($archived ? 'COALESCE(archived_at, UTC_TIMESTAMP())' : 'NULL') . ' WHERE id = ?', [$id]);
        return (bool) Db::run($this->db, "SELECT 1 FROM $table WHERE id = ?", [$id])->fetchColumn();
    }

    public function markReplied(int $id): bool
    {
        Db::run($this->db, 'UPDATE contact_messages SET replied_at = COALESCE(replied_at, UTC_TIMESTAMP()), read_at = COALESCE(read_at, UTC_TIMESTAMP()) WHERE id = ?', [$id]);
        return (bool) Db::run($this->db, 'SELECT 1 FROM contact_messages WHERE id = ?', [$id])->fetchColumn();
    }

    public static function url(string $kind, int $id): string
    {
        return ($kind === 'quote' ? '/admin/quotes/' : '/admin/messages/') . $id;
    }
}
