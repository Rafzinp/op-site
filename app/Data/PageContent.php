<?php
namespace Oslo\Data;

use Oslo\Db;
use PDO;

/** Text the admin adds to the built-in pages: an intro at the top and extra content at the bottom. */
final class PageContent
{
    public const MAX = 20000;

    public function __construct(private PDO $db) {}

    /** @return array{intro: string, extra: string} */
    public function get(string $path): array
    {
        return Db::run($this->db, 'SELECT intro, extra FROM page_content WHERE path = ?', [$path])->fetch() ?: ['intro' => '', 'extra' => ''];
    }

    public function save(string $path, string $intro, string $extra): void
    {
        if (trim($intro) === '' && trim($extra) === '') {
            Db::run($this->db, 'DELETE FROM page_content WHERE path = ?', [$path]);
            return;
        }
        Db::run($this->db, 'INSERT INTO page_content (path, intro, extra) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE intro = VALUES(intro), extra = VALUES(extra)', [$path, $intro, $extra]);
    }

    /** @return array<string,bool> paths that have text added, for the Pages list */
    public function edited(): array
    {
        return array_fill_keys($this->db->query('SELECT path FROM page_content')->fetchAll(PDO::FETCH_COLUMN), true);
    }
}
