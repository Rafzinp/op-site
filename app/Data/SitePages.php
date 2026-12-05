<?php
namespace Oslo\Data;

use Oslo\Db;
use Oslo\Site\Seo;
use PDO;

/** Pages the admin writes, shown on the website at /<address>.html. */
final class SitePages
{
    public const PER_PAGE = 20;
    public const STATUSES = ['all' => 'All', 'published' => 'Published', 'draft' => 'Drafts', 'trash' => 'Trash'];
    /** Addresses the website itself uses. */
    private const RESERVED = ['index', 'search', 'sitemap', 'robots', 'admin', 'api', 'product', 'products', 'assets', 'uploads', 'cart', 'checkout'];

    public function __construct(private PDO $db) {}

    private static function where(string $status): string
    {
        return match ($status) {
            'published' => 'deleted_at IS NULL AND published = 1',
            'draft' => 'deleted_at IS NULL AND published = 0',
            'trash' => 'deleted_at IS NOT NULL',
            default => 'deleted_at IS NULL',
        };
    }

    /** @return array<string,int> */
    public function counts(): array
    {
        $counts = [];
        foreach (array_keys(self::STATUSES) as $status) {
            $counts[$status] = (int) $this->db->query('SELECT COUNT(*) FROM site_pages WHERE ' . self::where($status))->fetchColumn();
        }
        return $counts;
    }

    /** @return array{rows: array, total: int, pages: int, page: int} */
    public function page(string $status, string $q, int $page): array
    {
        $where = self::where($status);
        $params = [];
        if ($q !== '') {
            $where .= ' AND (title LIKE ? OR slug LIKE ?)';
            $like = '%' . addcslashes($q, '\\%_') . '%';
            $params = [$like, $like];
        }
        $total = (int) Db::run($this->db, "SELECT COUNT(*) FROM site_pages WHERE $where", $params)->fetchColumn();
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($pages, max(1, $page));
        $rows = Db::run($this->db, "SELECT * FROM site_pages WHERE $where ORDER BY updated_at DESC, id DESC LIMIT " . self::PER_PAGE . ' OFFSET ' . (($page - 1) * self::PER_PAGE), $params)->fetchAll();
        return ['rows' => $rows, 'total' => $total, 'pages' => $pages, 'page' => $page];
    }

    public function find(int $id): ?array
    {
        return Db::run($this->db, 'SELECT * FROM site_pages WHERE id = ?', [$id])->fetch() ?: null;
    }

    public function findBySlug(string $slug): ?array
    {
        return Db::run($this->db, 'SELECT * FROM site_pages WHERE slug = ? AND deleted_at IS NULL', [$slug])->fetch() ?: null;
    }

    /** Pages visitors can open, for the sitemap and the SEO lists. */
    public function published(): array
    {
        return $this->db->query('SELECT slug, title, content, updated_at FROM site_pages WHERE published = 1 AND deleted_at IS NULL ORDER BY title')->fetchAll();
    }

    public function slugProblem(string $slug, ?int $exceptId): ?string
    {
        if (!preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug) || strlen($slug) > 80) {
            return 'Use lowercase letters, numbers and single hyphens, up to 80 characters.';
        }
        $fixed = array_map(static fn (string $path) => preg_replace('/\.html$/', '', ltrim($path, '/')), array_keys(Seo::pages()));
        if (in_array($slug, [...self::RESERVED, ...$fixed], true)) {
            return 'The website already uses this address. Choose another.';
        }
        $other = Db::run($this->db, 'SELECT deleted_at FROM site_pages WHERE slug = ? AND id <> ?', [$slug, $exceptId ?? 0])->fetch();
        if ($other) {
            return $other['deleted_at'] === null ? 'Another page already uses this address.' : 'A page in the trash uses this address. Delete it for good first, or choose another.';
        }
        if ((new Redirects($this->db))->find("/$slug.html")) {
            return 'A redirect already sends this address elsewhere. Remove the redirect first.';
        }
        return null;
    }

    public function save(?int $id, string $slug, string $title, string $content, bool $published): int
    {
        if ($id === null) {
            Db::run($this->db, 'INSERT INTO site_pages (slug, title, content, published) VALUES (?, ?, ?, ?)', [$slug, $title, $content, (int) $published]);
            return (int) $this->db->lastInsertId();
        }
        Db::run($this->db, 'UPDATE site_pages SET slug = ?, title = ?, content = ?, published = ? WHERE id = ?', [$slug, $title, $content, (int) $published, $id]);
        return $id;
    }

    public function trash(int $id): void
    {
        Db::run($this->db, 'UPDATE site_pages SET deleted_at = UTC_TIMESTAMP() WHERE id = ? AND deleted_at IS NULL', [$id]);
    }

    /** A page comes back as a draft, and only if its address was not taken in the meantime. */
    public function restore(int $id): bool
    {
        $page = $this->find($id);
        if (!$page || $page['deleted_at'] === null || $this->slugProblem($page['slug'], $id) !== null) {
            return false;
        }
        Db::run($this->db, 'UPDATE site_pages SET deleted_at = NULL, published = 0 WHERE id = ?', [$id]);
        return true;
    }

    public function delete(int $id): void
    {
        $page = $this->find($id);
        if ($page && $page['deleted_at'] !== null) {
            Db::run($this->db, 'DELETE FROM seo_meta WHERE path = ?', ["/{$page['slug']}.html"]);
            (new PageSections($this->db))->delete("/{$page['slug']}.html");
            Db::run($this->db, 'DELETE FROM site_pages WHERE id = ?', [$id]);
        }
    }
}
