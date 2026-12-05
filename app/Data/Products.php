<?php
namespace Oslo\Data;

use Oslo\Db;
use PDO;

final class Products
{
    private const COLUMNS = ['name', 'sku', 'category_id', 'material_id', 'short_description', 'price_qar', 'pack_quantity', 'badge', 'image_path', 'published',
        'subtitle', 'brand', 'about_note', 'description', 'show_latest'];
    /** What visitors may see: published and not in the trash. */
    public const LIVE = 'p.published = 1 AND p.deleted_at IS NULL';
    public const PER_PAGE_ADMIN = 20;

    public function __construct(private PDO $db) {}

    private static function marks(array $values): string
    {
        return implode(',', array_fill(0, count($values), '?'));
    }

    /** @return array{items: array, total: int, hasMore: bool} items are cumulative up to the requested page */
    public function search(ProductQuery $query, ?int $limit = null): array
    {
        $where = [self::LIVE];
        $params = [];
        foreach (preg_split('/\s+/u', $query->q, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $like = '%' . addcslashes($word, '\\%_') . '%';
            $where[] = '(p.name LIKE ? OR p.sku LIKE ? OR c.name LIKE ? OR m.name LIKE ? OR EXISTS (SELECT 1 FROM product_sizes s WHERE s.product_id = p.id AND s.label LIKE ?))';
            array_push($params, $like, $like, $like, $like, $like);
        }
        if ($query->category !== null) {
            $where[] = 'c.slug = ?';
            $params[] = $query->category;
        }
        if ($query->materials) {
            $where[] = 'p.material_id IN (' . self::marks($query->materials) . ')';
            array_push($params, ...$query->materials);
        }
        if ($query->types) {
            $where[] = 'EXISTS (SELECT 1 FROM product_types t WHERE t.product_id = p.id AND t.type_id IN (' . self::marks($query->types) . '))';
            array_push($params, ...$query->types);
        }
        $from = ' FROM products p LEFT JOIN categories c ON c.id = p.category_id LEFT JOIN materials m ON m.id = p.material_id WHERE ' . implode(' AND ', $where);
        $total = (int) Db::run($this->db, 'SELECT COUNT(*)' . $from, $params)->fetchColumn();
        $limit ??= $query->page * $this->perPage();
        $items = Db::run($this->db, 'SELECT p.*' . $from . ' ORDER BY ' . ProductQuery::SORTS[$query->sort][1] . " LIMIT $limit", $params)->fetchAll();
        return ['items' => $this->withSizes($items), 'total' => $total, 'hasMore' => $total > $limit];
    }

    /** How many products one "load more" step shows: the admin's Reading setting, else the default. */
    private function perPage(): int
    {
        $saved = (int) (new Settings($this->db))->get('reading.products_per_page');
        return $saved >= 4 && $saved <= 48 ? $saved : ProductQuery::PER_PAGE;
    }

    private function withSizes(array $products): array
    {
        if (!$products) {
            return [];
        }
        $ids = array_column($products, 'id');
        $sizes = [];
        foreach (Db::run($this->db, 'SELECT product_id, label FROM product_sizes WHERE product_id IN (' . self::marks($ids) . ') ORDER BY sort', $ids) as $row) {
            $sizes[$row['product_id']][] = $row['label'];
        }
        return array_map(static fn ($p) => $p + ['sizes' => $sizes[$p['id']] ?? []], $products);
    }

    /** Published products keyed by slug, in the order asked for. */
    public function bySlugs(array $slugs): array
    {
        $slugs = array_values(array_unique(array_filter($slugs, 'is_string')));
        if (!$slugs) {
            return [];
        }
        $rows = Db::run($this->db, 'SELECT * FROM products p WHERE ' . self::LIVE . ' AND slug IN (' . self::marks($slugs) . ')', $slugs)->fetchAll();
        $found = array_column($this->withSizes($rows), null, 'slug');
        foreach ($found as &$product) {
            $product['options'] = $this->labels('product_options', (int) $product['id']);
        }
        unset($product);
        $ordered = [];
        foreach ($slugs as $slug) {
            if (isset($found[$slug])) {
                $ordered[$slug] = $found[$slug];
            }
        }
        return $ordered;
    }

    private function labels(string $table, int $id): array
    {
        return Db::run($this->db, "SELECT label FROM $table WHERE product_id = ? ORDER BY sort", [$id])->fetchAll(PDO::FETCH_COLUMN);
    }

    /** The product with every detail, published or not. */
    public function find(int $id): ?array
    {
        $p = Db::run($this->db, 'SELECT p.*, c.name AS category_name, c.slug AS category_slug FROM products p LEFT JOIN categories c ON c.id = p.category_id WHERE p.id = ?', [$id])->fetch();
        if (!$p) {
            return null;
        }
        $p['sizes'] = $this->labels('product_sizes', $id);
        $p['options'] = $this->labels('product_options', $id);
        $p['specs'] = Db::run($this->db, 'SELECT label, value FROM product_specs WHERE product_id = ? ORDER BY sort', [$id])->fetchAll();
        $p['types'] = array_map('intval', Db::run($this->db, 'SELECT type_id FROM product_types WHERE product_id = ?', [$id])->fetchAll(PDO::FETCH_COLUMN));
        $p['highlights'] = $this->labels('product_highlights', $id);
        $p['faqs'] = Db::run($this->db, 'SELECT question, answer FROM product_faqs WHERE product_id = ? ORDER BY sort', [$id])->fetchAll();
        $p['gallery'] = Db::run($this->db, 'SELECT path FROM product_images WHERE product_id = ? ORDER BY sort', [$id])->fetchAll(PDO::FETCH_COLUMN);
        $p['related'] = Db::run($this->db, 'SELECT p2.* FROM product_related r JOIN products p2 ON p2.id = r.related_id WHERE r.product_id = ? ORDER BY r.sort', [$id])->fetchAll();
        return $p;
    }

    public function findPublished(string $slug): ?array
    {
        $id = Db::run($this->db, 'SELECT id FROM products p WHERE slug = ? AND ' . self::LIVE, [$slug])->fetchColumn();
        if ($id === false) {
            return null;
        }
        $p = $this->find((int) $id);
        $p['related'] = $this->withSizes(array_values(array_filter($p['related'], static fn ($r) => (bool) $r['published'] && $r['deleted_at'] === null)));
        return $p;
    }

    /** All products for the admin list. */
    public function adminList(string $q = ''): array
    {
        $like = '%' . addcslashes($q, '\\%_') . '%';
        return Db::run($this->db, 'SELECT p.*, c.name AS category_name FROM products p LEFT JOIN categories c ON c.id = p.category_id WHERE p.deleted_at IS NULL AND (p.name LIKE ? OR p.sku LIKE ?) ORDER BY p.name', [$like, $like])->fetchAll();
    }

    /**
     * $data: every column in COLUMNS plus sizes, options (string lists), specs (list of [label, value]),
     * related and types (id lists). The slug is set once, so saved links keep working after a rename.
     */
    public function save(?int $id, array $data): int
    {
        $data += ['subtitle' => '', 'brand' => '', 'about_note' => '', 'description' => null, 'show_latest' => 0, 'highlights' => [], 'faqs' => [], 'gallery' => []];
        $values = array_map(static fn ($c) => $data[$c], self::COLUMNS);
        $own = !$this->db->inTransaction();
        $own && $this->db->beginTransaction();
        try {
            if ($id === null) {
                $columns = implode(', ', self::COLUMNS);
                Db::run($this->db, "INSERT INTO products (slug, $columns) VALUES (" . self::marks([0, ...self::COLUMNS]) . ')',
                    [$data['slug'] ?? Slug::unique($this->db, 'products', $data['name']), ...$values]);
                $id = (int) $this->db->lastInsertId();
            } else {
                $set = implode(', ', array_map(static fn ($c) => "$c = ?", self::COLUMNS));
                Db::run($this->db, "UPDATE products SET $set WHERE id = ?", [...$values, $id]);
            }
            if ($id !== null && isset($data['slug']) && $data['slug'] !== '') {
                Db::run($this->db, 'UPDATE products SET slug = ? WHERE id = ?', [$data['slug'], $id]);
            }
            foreach (['product_sizes', 'product_options', 'product_specs', 'product_related', 'product_types', 'product_highlights', 'product_faqs', 'product_images'] as $table) {
                Db::run($this->db, "DELETE FROM $table WHERE product_id = ?", [$id]);
            }
            foreach (['product_sizes' => 'sizes', 'product_options' => 'options'] as $table => $key) {
                foreach (array_values($data[$key]) as $sort => $label) {
                    Db::run($this->db, "INSERT INTO $table (product_id, sort, label) VALUES (?, ?, ?)", [$id, $sort, $label]);
                }
            }
            foreach (array_values($data['highlights']) as $sort => $label) {
                Db::run($this->db, 'INSERT INTO product_highlights (product_id, sort, label) VALUES (?, ?, ?)', [$id, $sort, $label]);
            }
            foreach (array_values($data['faqs']) as $sort => [$question, $answer]) {
                Db::run($this->db, 'INSERT INTO product_faqs (product_id, sort, question, answer) VALUES (?, ?, ?, ?)', [$id, $sort, $question, $answer]);
            }
            foreach (array_values($data['gallery']) as $sort => $path) {
                Db::run($this->db, 'INSERT INTO product_images (product_id, sort, path) VALUES (?, ?, ?)', [$id, $sort, $path]);
            }
            foreach (array_values($data['specs']) as $sort => [$label, $value]) {
                Db::run($this->db, 'INSERT INTO product_specs (product_id, sort, label, value) VALUES (?, ?, ?, ?)', [$id, $sort, $label, $value]);
            }
            foreach (array_values(array_unique($data['related'])) as $sort => $related) {
                if ((int) $related !== $id) {
                    Db::run($this->db, 'INSERT INTO product_related (product_id, related_id, sort) SELECT ?, id, ? FROM products WHERE id = ?', [$id, $sort, $related]);
                }
            }
            foreach (array_unique($data['types']) as $type) {
                Db::run($this->db, 'INSERT INTO product_types (product_id, type_id) SELECT ?, id FROM types WHERE id = ?', [$id, $type]);
            }
            $own && $this->db->commit();
        } catch (\Throwable $e) {
            $own && $this->db->rollBack();
            throw $e;
        }
        return $id;
    }

    public function delete(int $id): void
    {
        if (Db::run($this->db, 'SELECT 1 FROM quote_items WHERE product_id = ? LIMIT 1', [$id])->fetchColumn()) {
            throw new \DomainException('A quote request uses this product. Hide it instead: untick Published.');
        }
        Db::run($this->db, 'DELETE FROM products WHERE id = ?', [$id]);
    }

    public const STATUSES = ['all' => 'All', 'published' => 'Published', 'draft' => 'Drafts', 'trash' => 'Trash'];

    private static function statusWhere(string $status): string
    {
        return match ($status) {
            'published' => 'p.deleted_at IS NULL AND p.published = 1',
            'draft' => 'p.deleted_at IS NULL AND p.published = 0',
            'trash' => 'p.deleted_at IS NOT NULL',
            default => 'p.deleted_at IS NULL',
        };
    }

    /** @return array<string,int> product counts for the list tabs */
    public function statusCounts(): array
    {
        $counts = [];
        foreach (array_keys(self::STATUSES) as $status) {
            $counts[$status] = (int) $this->db->query('SELECT COUNT(*) FROM products p WHERE ' . self::statusWhere($status))->fetchColumn();
        }
        return $counts;
    }

    /** One page of the admin list. @return array{rows: array, total: int, pages: int, page: int} */
    public function adminPage(string $status, string $q, int $category, int $page): array
    {
        $where = [self::statusWhere($status)];
        $params = [];
        if ($q !== '') {
            $like = '%' . addcslashes($q, '\\%_') . '%';
            $where[] = '(p.name LIKE ? OR p.sku LIKE ?)';
            array_push($params, $like, $like);
        }
        if ($category > 0) {
            $where[] = 'p.category_id = ?';
            $params[] = $category;
        }
        $from = ' FROM products p LEFT JOIN categories c ON c.id = p.category_id WHERE ' . implode(' AND ', $where);
        $total = (int) Db::run($this->db, 'SELECT COUNT(*)' . $from, $params)->fetchColumn();
        $pages = max(1, (int) ceil($total / self::PER_PAGE_ADMIN));
        $page = min($pages, max(1, $page));
        $rows = Db::run($this->db, 'SELECT p.*, c.name AS category_name' . $from . ' ORDER BY p.updated_at DESC, p.id DESC LIMIT ' . self::PER_PAGE_ADMIN . ' OFFSET ' . (($page - 1) * self::PER_PAGE_ADMIN), $params)->fetchAll();
        return ['rows' => $rows, 'total' => $total, 'pages' => $pages, 'page' => $page];
    }

    public function slugTaken(string $slug, ?int $exceptId): bool
    {
        return (bool) Db::run($this->db, 'SELECT 1 FROM products WHERE slug = ? AND id <> ?', [$slug, $exceptId ?? 0])->fetchColumn();
    }

    /** @param list<int> $ids */
    public function setPublished(array $ids, bool $published): int
    {
        return $ids ? Db::run($this->db, 'UPDATE products SET published = ? WHERE deleted_at IS NULL AND id IN (' . self::marks($ids) . ')', [(int) $published, ...$ids])->rowCount() : 0;
    }

    /** @param list<int> $ids */
    public function trash(array $ids): int
    {
        return $ids ? Db::run($this->db, 'UPDATE products SET deleted_at = UTC_TIMESTAMP() WHERE deleted_at IS NULL AND id IN (' . self::marks($ids) . ')', $ids)->rowCount() : 0;
    }

    /** @param list<int> $ids */
    public function restore(array $ids): int
    {
        return $ids ? Db::run($this->db, 'UPDATE products SET deleted_at = NULL, published = 0 WHERE deleted_at IS NOT NULL AND id IN (' . self::marks($ids) . ')', $ids)->rowCount() : 0;
    }

    /**
     * Removes products that are in the trash for good. Products that a quote request uses stay in the trash.
     * @param list<int> $ids @return array{deleted: int, kept: int}
     */
    public function deleteTrashed(array $ids): array
    {
        $deleted = $kept = 0;
        foreach ($ids as $id) {
            if (!Db::run($this->db, 'SELECT 1 FROM products WHERE id = ? AND deleted_at IS NOT NULL', [$id])->fetchColumn()) {
                continue;
            }
            try {
                $this->delete($id);
                $deleted++;
            } catch (\DomainException) {
                $kept++;
            }
        }
        return ['deleted' => $deleted, 'kept' => $kept];
    }

    /** A copy that starts as a draft, so it cannot go live by accident. */
    public function duplicate(int $id): ?int
    {
        $p = $this->find($id);
        if (!$p) {
            return null;
        }
        $data = [];
        foreach (self::COLUMNS as $column) {
            $data[$column] = $p[$column];
        }
        $data['name'] = mb_substr('Copy of ' . $p['name'], 0, 120);
        $data['sku'] = null;
        $data['published'] = 0;
        $data['show_latest'] = 0;
        $data['faqs'] = array_map(static fn ($f) => [$f['question'], $f['answer']], $p['faqs']);
        $data['specs'] = array_map(static fn ($s) => [$s['label'], $s['value']], $p['specs']);
        $data += ['sizes' => $p['sizes'], 'options' => $p['options'], 'highlights' => $p['highlights'], 'gallery' => $p['gallery'], 'types' => $p['types'], 'related' => array_map(static fn ($r) => (int) $r['id'], $p['related'])];
        return $this->save(null, $data);
    }

    /** Facet counts over published products. */
    public function facets(): array
    {
        return [
            'categories' => $this->db->query('SELECT c.id, c.slug, c.name, COUNT(p.id) AS n FROM categories c JOIN products p ON p.category_id = c.id AND p.published = 1 AND p.deleted_at IS NULL GROUP BY c.id ORDER BY c.sort, c.name')->fetchAll(),
            'materials' => $this->db->query('SELECT m.id, m.name, COUNT(p.id) AS n FROM materials m JOIN products p ON p.material_id = m.id AND p.published = 1 AND p.deleted_at IS NULL GROUP BY m.id ORDER BY m.sort, m.name')->fetchAll(),
            'types' => $this->db->query('SELECT t.id, t.name, COUNT(p.id) AS n FROM types t JOIN product_types pt ON pt.type_id = t.id JOIN products p ON p.id = pt.product_id AND p.published = 1 AND p.deleted_at IS NULL GROUP BY t.id ORDER BY t.sort, t.name')->fetchAll(),
        ];
    }

    public function latest(int $n): array
    {
        $items = $this->search(new ProductQuery())['items'];
        // products the admin marked "show in latest" come first, then the newest
        usort($items, static fn ($a, $b) => (int) $b['show_latest'] <=> (int) $a['show_latest']);
        return array_slice($items, 0, $n);
    }
}
