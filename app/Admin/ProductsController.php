<?php
namespace Oslo\Admin;

use Oslo\Data\Categories;
use Oslo\Data\Lookups;
use Oslo\Data\Products;
use Oslo\Data\Redirects;
use Oslo\Db;
use Oslo\Http\App;
use Oslo\Http\Request;
use Oslo\Http\Response;
use Oslo\Site\Seo;
use Oslo\Uploads\ImageStore;
use Oslo\Uploads\UploadError;

final class ProductsController
{
    private const MAX_GALLERY = 8;
    private const BLANK = ['id' => null, 'name' => '', 'slug' => '', 'category_id' => '', 'material_id' => '', 'badge' => '', 'sizes' => [], 'price_qar' => '', 'sku' => '',
        'short_description' => '', 'pack_quantity' => '', 'options' => [], 'specs' => [], 'related' => [], 'types' => [], 'published' => 1, 'image_path' => '',
        'subtitle' => '', 'brand' => '', 'about_note' => '', 'description' => '', 'show_latest' => 0, 'highlights' => [], 'faqs' => [], 'gallery' => [], 'meta_title' => '', 'meta_description' => ''];

    public static function routes(App $app): void
    {
        $r = $app->router;
        $r->get('/admin/products', self::index(...));
        $r->get('/admin/products/export', self::export(...));
        $r->post('/admin/products/bulk', self::bulk(...));
        $r->get('/admin/products/new', fn (App $a) => self::form($a, self::view(self::BLANK)));
        $r->post('/admin/products/new', fn (App $a, Request $q) => self::save($a, $q, self::BLANK));
        $r->get('/admin/products/{id}', fn (App $a, Request $q, array $p) => ($found = (new Products($a->db))->find((int) $p['id']))
            ? self::form($a, self::view(self::withSeo($a, $found))) : $a->error($q, 404, 'Page not found.'));
        $r->post('/admin/products/{id}', fn (App $a, Request $q, array $p) => ($found = (new Products($a->db))->find((int) $p['id']))
            ? self::save($a, $q, self::withSeo($a, $found)) : $a->error($q, 404, 'Page not found.'));
        $r->post('/admin/products/{id}/trash', fn (App $a, Request $q, array $p) => self::one($a, $q, (int) $p['id'], 'trash'));
        $r->post('/admin/products/{id}/restore', fn (App $a, Request $q, array $p) => self::one($a, $q, (int) $p['id'], 'restore'));
        $r->post('/admin/products/{id}/duplicate', function (App $a, Request $q, array $p) {
            $copy = (new Products($a->db))->duplicate((int) $p['id']);
            return $copy === null ? $a->error($q, 404, 'Page not found.') : Page::done($a, 'Copied. The copy is a draft: check it, then publish it.', "/admin/products/$copy");
        });
        $r->post('/admin/products/{id}/delete', function (App $a, Request $q, array $p) {
            try {
                (new Products($a->db))->delete((int) $p['id']);
            } catch (\DomainException $e) {
                return Page::done($a, $e->getMessage(), '/admin/products/' . (int) $p['id']);
            }
            return Page::done($a, 'Product deleted.', '/admin/products');
        });
    }

    private static function index(App $app, Request $req): Response
    {
        $products = new Products($app->db);
        $status = array_key_exists($req->param('status'), Products::STATUSES) ? $req->param('status') : 'all';
        $category = (int) $req->param('category');
        $list = $products->adminPage($status, $req->param('q'), $category, (int) $req->param('page'));
        return Page::render($app, 'products', $list + [
            'status' => $status, 'q' => $req->param('q'), 'category' => $category, 'counts' => $products->statusCounts(), 'categories' => (new Categories($app->db))->all(),
        ], 'Products');
    }

    /** @param 'trash'|'restore' $action */
    private static function one(App $app, Request $req, int $id, string $action): Response
    {
        $products = new Products($app->db);
        if (!$products->find($id)) {
            return $app->error($req, 404, 'Page not found.');
        }
        $action === 'trash' ? $products->trash([$id]) : $products->restore([$id]);
        return Page::done($app, $action === 'trash' ? 'Moved to the trash. It is no longer on the website.' : 'Restored as a draft. Publish it when it is ready.', '/admin/products' . ($action === 'trash' ? '' : '?status=trash'));
    }

    private static function bulk(App $app, Request $req): Response
    {
        $ids = array_values(array_unique(array_map('intval', array_filter((array) ($req->post['ids'] ?? []), 'is_numeric'))));
        $action = $req->input('action');
        $back = '/admin/products' . (array_key_exists($req->input('status'), Products::STATUSES) && $req->input('status') !== 'all' ? '?status=' . $req->input('status') : '');
        if (!$ids) {
            return Page::done($app, 'Tick the products you want to change first.', $back);
        }
        $products = new Products($app->db);
        $message = match ($action) {
            'publish' => $products->setPublished($ids, true) . ' published.',
            'unpublish' => $products->setPublished($ids, false) . ' moved to drafts.',
            'trash' => $products->trash($ids) . ' moved to the trash.',
            'restore' => $products->restore($ids) . ' restored as drafts.',
            'delete' => (static function () use ($products, $ids): string {
                $r = $products->deleteTrashed($ids);
                return $r['deleted'] . ' deleted for good.' . ($r['kept'] ? " {$r['kept']} kept because a quote request uses them." : '');
            })(),
            default => null,
        };
        return Page::done($app, $message ?? 'Choose what to do with the selected products.', $back);
    }

    private static function export(App $app): Response
    {
        $rows = [['Name', 'SKU', 'Category', 'Price (QAR)', 'Pack quantity', 'Status', 'Updated (UTC)', 'Address']];
        foreach ($app->db->query('SELECT p.*, c.name AS category_name FROM products p LEFT JOIN categories c ON c.id = p.category_id WHERE p.deleted_at IS NULL ORDER BY p.name')->fetchAll() as $p) {
            $rows[] = [$p['name'], $p['sku'], $p['category_name'], $p['price_qar'], $p['pack_quantity'], $p['published'] ? 'Published' : 'Draft', $p['updated_at'], $app->url('/product/' . $p['slug'])];
        }
        return new Response(200, ['Content-Type' => 'text/csv; charset=utf-8', 'Content-Disposition' => 'attachment; filename="products-' . gmdate('Y-m-d') . '.csv"', 'Cache-Control' => 'no-store'], csv_encode($rows));
    }

    /** Adds the search title and description saved for this product. */
    private static function withSeo(App $app, array $p): array
    {
        $o = Seo::overrides($app->db)['/product/' . $p['slug']] ?? ['title' => '', 'description' => ''];
        return $p + ['meta_title' => $o['title'], 'meta_description' => $o['description']];
    }

    /** Database shape -> the strings the form shows. */
    private static function view(array $p): array
    {
        return ['sizes' => implode("\n", $p['sizes']), 'options' => implode("\n", $p['options']), 'highlights' => implode("\n", $p['highlights']),
            'specs' => implode("\n", array_map(static fn ($s) => "{$s['label']}: {$s['value']}", $p['specs'])),
            'faqs' => implode("\n\n", array_map(static fn ($f) => is_array($f) ? "{$f['question']}\n{$f['answer']}" : (string) $f, $p['faqs'])),
            'price' => (string) $p['price_qar'], 'related' => array_map(static fn ($r) => (int) (is_array($r) ? $r['id'] : $r), $p['related']),
            'description' => (string) ($p['description'] ?? '')] + $p;
    }

    private static function form(App $app, array $values, array $errors = [], int $status = 200): Response
    {
        $products = new Products($app->db);
        $title = $values['meta_title'] !== '' ? $values['meta_title'] : ($values['name'] !== '' ? $values['name'] . Seo::SUFFIX : '');
        $description = $values['meta_description'] !== '' ? $values['meta_description'] : mb_substr($values['short_description'], 0, 160);
        $faqs = self::faqs((string) $values['faqs']);
        $words = str_word_count(strip_tags((string) $values['short_description']));
        $checks = Seo::checks($title, $description, $values['image_path'] !== '', (bool) $values['published'], [
            ["Short description answers in 40 to 60 words (now $words)", $words >= 40 && $words <= 60],
            ['A category is chosen', (string) $values['category_id'] !== ''],
            ['Brand is filled in', trim((string) $values['brand']) !== ''],
            ['At least 3 specifications (now ' . count(self::lines((string) $values['specs'])) . ')', count(self::lines((string) $values['specs'])) >= 3],
            ['At least 3 questions and answers (now ' . count($faqs) . ')', count($faqs) >= 3],
        ]);
        return Page::render($app, 'product-edit', [
            'p' => $values, 'errors' => $errors, 'checks' => $checks,
            'categories' => (new Categories($app->db))->all(),
            'materials' => (new Lookups($app->db))->all('materials'),
            'types' => (new Lookups($app->db))->all('types'),
            'others' => array_filter($products->adminList(), static fn ($o) => $o['id'] !== $values['id']),
        ], $values['id'] ? 'Edit product' : 'New product', $status);
    }

    private static function lines(string $text): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/u', $text) ?: []), static fn ($l) => $l !== ''));
    }

    /** Question on the first line, answer on the next lines, a blank line between pairs. @return list<array{0: string, 1: string}> */
    private static function faqs(string $text): array
    {
        $pairs = [];
        foreach (preg_split('/\R\s*\R/u', trim($text)) ?: [] as $block) {
            $lines = self::lines($block);
            if ($lines) {
                $pairs[] = [array_shift($lines), implode("\n", $lines)];
            }
        }
        return $pairs;
    }

    /** One list of single uploads from either shape of $_FILES for a multiple file field. */
    private static function uploads(mixed $field): array
    {
        if (!is_array($field)) {
            return [];
        }
        if (isset($field['name']) && is_array($field['name'])) {
            $out = [];
            foreach (array_keys($field['name']) as $i) {
                $out[] = ['name' => $field['name'][$i], 'type' => $field['type'][$i] ?? '', 'tmp_name' => $field['tmp_name'][$i] ?? '', 'error' => $field['error'][$i] ?? UPLOAD_ERR_NO_FILE, 'size' => $field['size'][$i] ?? 0];
            }
            $field = $out;
        } elseif (isset($field['name'])) {
            $field = [$field];
        }
        return array_values(array_filter($field, static fn ($f) => ImageStore::wasSent($f)));
    }

    private static function save(App $app, Request $req, array $existing): Response
    {
        $typed = [];
        foreach (['name', 'slug', 'category_id', 'material_id', 'badge', 'sizes', 'price', 'sku', 'short_description', 'pack_quantity', 'options', 'specs', 'subtitle', 'brand', 'about_note', 'highlights', 'meta_title', 'meta_description'] as $field) {
            $typed[$field] = $req->input($field);
        }
        // long text keeps its line breaks and inner spacing
        $typed['description'] = trim((string) ($req->post['description'] ?? ''));
        $typed['faqs'] = trim((string) ($req->post['faqs'] ?? ''));
        $ids = static fn (string $k): array => array_values(array_map('intval', array_filter((array) ($req->post[$k] ?? []), 'is_numeric')));
        $keep = array_values(array_intersect($existing['gallery'], array_map('strval', (array) ($req->post['keep_gallery'] ?? []))));
        $typed += ['published' => $req->input('published') === '1' ? 1 : 0, 'show_latest' => $req->input('show_latest') === '1' ? 1 : 0, 'related' => $ids('related'), 'types' => $ids('types')];

        $errors = [];
        $limit = static function (string $field, int $max, string $label) use ($typed, &$errors): void {
            if (mb_strlen($typed[$field]) > $max) {
                $errors[$field] = "$label can be up to $max characters.";
            }
        };
        if ($typed['name'] === '') {
            $errors['name'] = 'Enter a name.';
        }
        $limit('name', 120, 'The name');
        $limit('badge', 30, 'The badge');
        $limit('sku', 60, 'The SKU');
        $limit('short_description', 1000, 'The description');
        $limit('subtitle', 160, 'The subtitle');
        $limit('brand', 80, 'The brand');
        $limit('about_note', 300, 'The note');
        $limit('meta_title', 70, 'The search title');
        $limit('meta_description', 300, 'The search description');
        $limit('description', 20000, 'The description');
        $products = new Products($app->db);
        if ($typed['slug'] !== '') {
            if (!preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $typed['slug']) || strlen($typed['slug']) > 80) {
                $errors['slug'] = 'Use lowercase letters, numbers and single hyphens, up to 80 characters.';
            } elseif ($products->slugTaken($typed['slug'], $existing['id'] ? (int) $existing['id'] : null)) {
                $errors['slug'] = 'Another product already uses this address.';
            }
        }
        if ($typed['price'] !== '' && !preg_match('/^\d{1,6}(\.\d{1,2})?$/', $typed['price'])) {
            $errors['price'] = 'Enter a price such as 165 or 165.50, or leave it blank for "Price on request".';
        }
        if ($typed['pack_quantity'] !== '' && !preg_match('/^[1-9]\d{0,6}$/', $typed['pack_quantity'])) {
            $errors['pack_quantity'] = 'Enter a whole number, or leave it blank.';
        }
        foreach (['sizes' => 40, 'options' => 40, 'highlights' => 160] as $field => $max) {
            foreach (self::lines($typed[$field]) as $line) {
                if (mb_strlen($line) > $max) {
                    $errors[$field] = "Each line can be up to $max characters.";
                }
            }
        }
        $specs = [];
        foreach (self::lines($typed['specs']) as $line) {
            [$label, $value] = array_map('trim', explode(':', $line, 2)) + [1 => ''];
            if ($label === '' || $value === '' || mb_strlen($label) > 60 || mb_strlen($value) > 200) {
                $errors['specs'] = 'Write each line as "Label: value".';
            }
            $specs[] = [$label, $value];
        }
        $faqs = self::faqs($typed['faqs']);
        foreach ($faqs as [$question, $answer]) {
            if ($answer === '' || mb_strlen($question) > 200 || mb_strlen($answer) > 2000) {
                $errors['faqs'] = 'Write each question on one line, its answer on the next lines, and leave a blank line between questions.';
            }
        }
        foreach (['category_id' => 'categories', 'material_id' => 'materials'] as $field => $table) {
            if ($typed[$field] !== '' && !Db::run($app->db, "SELECT 1 FROM $table WHERE id = ?", [(int) $typed[$field]])->fetchColumn()) {
                $errors[$field] = 'Choose one from the list.';
            }
        }
        $image = $existing['image_path'];
        $file = $req->files['image'] ?? null;
        $extra = self::uploads($req->files['gallery'] ?? null);
        if (!ImageStore::wasSent($file) && $image === '') {
            $errors['image'] = 'Choose a product image.';
        }
        if (count($keep) + count($extra) > self::MAX_GALLERY) {
            $errors['gallery'] = 'A product can have up to ' . self::MAX_GALLERY . ' extra images.';
        }
        $gallery = $keep;
        if (!$errors) {
            $store = new ImageStore($app->config->get('app.public'));
            try {
                if (ImageStore::wasSent($file)) {
                    $image = $store->store($file, 'products');
                }
            } catch (UploadError $e) {
                $errors['image'] = $e->getMessage();
            }
            try {
                foreach ($extra as $upload) {
                    $gallery[] = $store->store($upload, 'products');
                }
            } catch (UploadError $e) {
                $errors['gallery'] = $e->getMessage();
            }
        }
        if ($errors) {
            return self::form($app, self::view(array_merge($typed, [
                'id' => $existing['id'], 'price_qar' => $typed['price'], 'image_path' => $existing['image_path'], 'gallery' => $keep, 'slug' => $typed['slug'] ?: ($existing['slug'] ?? ''),
                'sizes' => self::lines($typed['sizes']), 'options' => self::lines($typed['options']), 'highlights' => self::lines($typed['highlights']),
                'specs' => array_map(static fn ($s) => ['label' => $s[0], 'value' => $s[1]], $specs), 'faqs' => $typed['faqs'] === '' ? [] : [$typed['faqs']],
            ])), $errors, 422);
        }
        $oldSlug = $existing['slug'] ?? '';
        $id = $products->save($existing['id'] ? (int) $existing['id'] : null, [
            'name' => $typed['name'], 'short_description' => $typed['short_description'], 'published' => $typed['published'], 'show_latest' => $typed['show_latest'],
            'category_id' => $typed['category_id'] === '' ? null : (int) $typed['category_id'],
            'material_id' => $typed['material_id'] === '' ? null : (int) $typed['material_id'],
            'price_qar' => $typed['price'] === '' ? null : $typed['price'],
            'pack_quantity' => $typed['pack_quantity'] === '' ? null : (int) $typed['pack_quantity'],
            'sku' => $typed['sku'] ?: null, 'badge' => $typed['badge'] ?: null, 'image_path' => $image,
            'subtitle' => $typed['subtitle'], 'brand' => $typed['brand'], 'about_note' => $typed['about_note'], 'description' => $typed['description'] === '' ? null : $typed['description'],
            'sizes' => self::lines($typed['sizes']), 'options' => self::lines($typed['options']), 'highlights' => self::lines($typed['highlights']), 'specs' => $specs, 'faqs' => $faqs, 'gallery' => $gallery,
            'related' => $typed['related'], 'types' => $typed['types'],
        ] + ($typed['slug'] !== '' ? ['slug' => $typed['slug']] : []));
        $slug = (string) $products->find($id)['slug'];
        self::afterSlug($app, $oldSlug, $slug);
        self::saveSeo($app, $slug, $typed['meta_title'], $typed['meta_description']);
        return Page::done($app, 'Product saved. The website shows the change now.', '/admin/products');
    }

    /** A renamed address keeps working: the old one redirects to the new one, and the saved search text moves with it. */
    private static function afterSlug(App $app, string $old, string $new): void
    {
        if ($old === '' || $old === $new) {
            return;
        }
        $redirects = new Redirects($app->db);
        if ($existing = $redirects->find("/product/$new")) {
            $redirects->delete((int) $existing['id']);
        }
        if (!$redirects->find("/product/$old")) {
            $redirects->add("/product/$old", "/product/$new", 301);
        }
        Db::run($app->db, 'DELETE FROM seo_meta WHERE path = ?', ["/product/$new"]);
        Db::run($app->db, 'UPDATE seo_meta SET path = ? WHERE path = ?', ["/product/$new", "/product/$old"]);
    }

    private static function saveSeo(App $app, string $slug, string $title, string $description): void
    {
        $path = "/product/$slug";
        Db::run($app->db, 'INSERT INTO seo_meta (path, title, description) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE title = VALUES(title), description = VALUES(description)', [$path, $title, $description]);
        Seo::tidy($app->db, $path);
    }
}
