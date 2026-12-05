<?php
namespace Oslo\Data;

use Oslo\Db;
use PDO;

/** The blocks the admin adds to a page, in order. */
final class PageSections
{
    public function __construct(private PDO $db) {}

    /** @return list<array{type: string, place: string, visible: int, data: array<string,string>}> */
    public function all(string $path): array
    {
        $rows = Db::run($this->db, 'SELECT type, place, visible, data FROM page_sections WHERE path = ? ORDER BY sort, id', [$path])->fetchAll();
        return array_map(static fn (array $r): array => ['type' => $r['type'], 'place' => $r['place'], 'visible' => (int) $r['visible'], 'data' => (array) json_decode($r['data'], true)], $rows);
    }

    public function replace(string $path, array $sections): void
    {
        $this->db->beginTransaction();
        try {
            $this->delete($path);
            foreach (array_values($sections) as $i => $s) {
                Db::run($this->db, 'INSERT INTO page_sections (path, place, sort, type, data, visible) VALUES (?, ?, ?, ?, ?, ?)',
                    [$path, $s['place'], $i + 1, $s['type'], json_encode($s['data'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), $s['visible']]);
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function move(string $from, string $to): void
    {
        $this->delete($to);
        Db::run($this->db, 'UPDATE page_sections SET path = ? WHERE path = ?', [$to, $from]);
    }

    public function delete(string $path): void
    {
        Db::run($this->db, 'DELETE FROM page_sections WHERE path = ?', [$path]);
    }
}
