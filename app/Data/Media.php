<?php
namespace Oslo\Data;

use Oslo\Db;
use PDO;

/** The library of uploaded images and documents. */
final class Media
{
    public const PER_PAGE = 24;
    public const KINDS = ['all' => 'All files', 'image' => 'Images', 'document' => 'Documents'];

    public function __construct(private PDO $db) {}

    public function add(string $path, string $name, string $kind, string $mime, int $size, ?int $width = null, ?int $height = null): void
    {
        Db::run($this->db, 'INSERT IGNORE INTO media (path, name, kind, mime, size, width, height) VALUES (?, ?, ?, ?, ?, ?, ?)', [$path, mb_substr($name, 0, 150), $kind, $mime, $size, $width, $height]);
    }

    /** Records an image that is already saved under public/uploads (for example one uploaded with a product). */
    public function addImageFile(string $publicDir, string $path, string $name = ''): void
    {
        $file = $publicDir . $path;
        $info = is_file($file) ? @getimagesize($file) : false;
        $this->add($path, $name !== '' ? $name : basename($path), 'image', $info ? ($info['mime'] ?? 'image/webp') : 'image/webp', is_file($file) ? (int) filesize($file) : 0, $info[0] ?? null, $info[1] ?? null);
    }

    /** Brings the library in line with the folders: files uploaded elsewhere appear, files that are gone disappear. */
    public function sync(string $publicDir): void
    {
        foreach (glob($publicDir . '/uploads/{products,categories,media}/*.webp', GLOB_BRACE) ?: [] as $file) {
            $path = substr($file, strlen($publicDir));
            if (!Db::run($this->db, 'SELECT 1 FROM media WHERE path = ?', [$path])->fetchColumn()) {
                $this->addImageFile($publicDir, $path);
            }
        }
        foreach ($this->db->query('SELECT id, path FROM media')->fetchAll() as $row) {
            if (!is_file($publicDir . $row['path'])) {
                Db::run($this->db, 'DELETE FROM media WHERE id = ?', [$row['id']]);
            }
        }
    }

    /** @return array<string,int> */
    public function counts(string $q): array
    {
        [$where, $params] = self::where('all', $q);
        $rows = Db::run($this->db, "SELECT kind, COUNT(*) AS n FROM media WHERE $where GROUP BY kind", $params)->fetchAll(PDO::FETCH_KEY_PAIR);
        return ['all' => array_sum($rows), 'image' => (int) ($rows['image'] ?? 0), 'document' => (int) ($rows['document'] ?? 0)];
    }

    private static function where(string $kind, string $q): array
    {
        $where = ['1 = 1'];
        $params = [];
        if (in_array($kind, ['image', 'document'], true)) {
            $where[] = 'kind = ?';
            $params[] = $kind;
        }
        if ($q !== '') {
            $where[] = 'name LIKE ?';
            $params[] = '%' . addcslashes($q, '\\%_') . '%';
        }
        return [implode(' AND ', $where), $params];
    }

    /** @return array{rows: array, total: int, pages: int, page: int} */
    public function page(string $kind, string $q, int $page): array
    {
        [$where, $params] = self::where($kind, $q);
        $total = (int) Db::run($this->db, "SELECT COUNT(*) FROM media WHERE $where", $params)->fetchColumn();
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($pages, max(1, $page));
        $rows = Db::run($this->db, "SELECT * FROM media WHERE $where ORDER BY id DESC LIMIT " . self::PER_PAGE . ' OFFSET ' . (($page - 1) * self::PER_PAGE), $params)->fetchAll();
        return ['rows' => $rows, 'total' => $total, 'pages' => $pages, 'page' => $page];
    }

    public function find(int $id): ?array
    {
        return Db::run($this->db, 'SELECT * FROM media WHERE id = ?', [$id])->fetch() ?: null;
    }

    /** Names of what shows this file, so it is not removed from under a product. @return list<string> */
    public function usedBy(string $path): array
    {
        $names = [];
        foreach (Db::run($this->db, 'SELECT name FROM products WHERE image_path = ? UNION SELECT p.name FROM product_images i JOIN products p ON p.id = i.product_id WHERE i.path = ?', [$path, $path])->fetchAll(PDO::FETCH_COLUMN) as $n) {
            $names[] = "product $n";
        }
        foreach (Db::run($this->db, 'SELECT name FROM categories WHERE image_path = ?', [$path])->fetchAll(PDO::FETCH_COLUMN) as $n) {
            $names[] = "category $n";
        }
        $like = '%' . addcslashes($path, '\\%_') . '%';
        foreach (Db::run($this->db, 'SELECT DISTINCT path FROM page_sections WHERE data LIKE ?', [$like])->fetchAll(PDO::FETCH_COLUMN) as $n) {
            $names[] = "a section on $n";
        }
        foreach (Db::run($this->db, 'SELECT label FROM social_links WHERE icon_path = ?', [$path])->fetchAll(PDO::FETCH_COLUMN) as $n) {
            $names[] = "social link $n";
        }
        return $names;
    }

    public function delete(int $id): void
    {
        Db::run($this->db, 'DELETE FROM media WHERE id = ?', [$id]);
    }
}
