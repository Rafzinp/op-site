<?php
namespace Oslo\Admin;

use Oslo\Data\Categories;
use Oslo\Data\Lookups;
use Oslo\Data\Products;
use Oslo\Http\App;
use Oslo\Http\Request;
use Oslo\Http\Response;
use Oslo\Uploads\ImageStore;
use Oslo\Uploads\UploadError;

final class ProductsController
{
    private const BLANK = ['id' => null, 'name' => '', 'category_id' => '', 'material_id' => '', 'badge' => '', 'sizes' => [], 'price_qar' => '', 'sku' => '',
        'short_description' => '', 'pack_quantity' => '', 'options' => [], 'specs' => [], 'related' => [], 'types' => [], 'published' => 1, 'image_path' => ''];

    public static function routes(App $app): void
    {
        $r = $app->router;
        $r->get('/admin/products', fn (App $a, Request $q) => Page::render($a, 'products',
            ['products' => (new Products($a->db))->adminList($q->param('q')), 'q' => $q->param('q')], 'Products'));
        $r->get('/admin/products/new', fn (App $a) => self::form($a, self::view(self::BLANK)));
        $r->post('/admin/products/new', fn (App $a, Request $q) => self::save($a, $q, self::BLANK));
        $r->get('/admin/products/{id}', fn (App $a, Request $q, array $p) => ($found = (new Products($a->db))->find((int) $p['id']))
            ? self::form($a, self::view($found)) : $a->error($q, 404, 'Page not found.'));
        $r->post('/admin/products/{id}', fn (App $a, Request $q, array $p) => ($found = (new Products($a->db))->find((int) $p['id']))
            ? self::save($a, $q, $found) : $a->error($q, 404, 'Page not found.'));
        $r->post('/admin/products/{id}/delete', function (App $a, Request $q, array $p) {
            try {
                (new Products($a->db))->delete((int) $p['id']);
            } catch (\DomainException $e) {
                return Page::done($a, $e->getMessage(), '/admin/products/' . (int) $p['id']);
            }
            return Page::done($a, 'Product deleted.', '/admin/products');
        });
    }

    /** Database shape -> the strings the form shows. */
    private static function view(array $p): array
    {
        return ['sizes' => implode("\n", $p['sizes']), 'options' => implode("\n", $p['options']),
            'specs' => implode("\n", array_map(static fn ($s) => "{$s['label']}: {$s['value']}", $p['specs'])),
            'price' => (string) $p['price_qar'], 'related' => array_map(static fn ($r) => (int) (is_array($r) ? $r['id'] : $r), $p['related'])] + $p;
    }

    private static function form(App $app, array $values, array $errors = [], int $status = 200): Response
    {
        return Page::render($app, 'product-edit', [
            'p' => $values, 'errors' => $errors,
            'categories' => (new Categories($app->db))->all(),
            'materials' => (new Lookups($app->db))->all('materials'),
            'types' => (new Lookups($app->db))->all('types'),
            'others' => array_filter((new Products($app->db))->adminList(), static fn ($o) => $o['id'] !== $values['id']),
        ], $values['id'] ? 'Edit product' : 'New product', $status);
    }

    private static function lines(string $text): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/u', $text) ?: []), static fn ($l) => $l !== ''));
    }

    private static function save(App $app, Request $req, array $existing): Response
    {
        $typed = [];
        foreach (['name', 'category_id', 'material_id', 'badge', 'sizes', 'price', 'sku', 'short_description', 'pack_quantity', 'options', 'specs'] as $field) {
            $typed[$field] = $req->input($field);
        }
        $ids = static fn (string $k): array => array_values(array_map('intval', array_filter((array) ($req->post[$k] ?? []), 'is_numeric')));
        $typed += ['published' => $req->input('published') === '1' ? 1 : 0, 'related' => $ids('related'), 'types' => $ids('types')];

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
        if ($typed['price'] !== '' && !preg_match('/^\d{1,6}(\.\d{1,2})?$/', $typed['price'])) {
            $errors['price'] = 'Enter a price such as 165 or 165.50, or leave it blank for "Price on request".';
        }
        if ($typed['pack_quantity'] !== '' && !preg_match('/^[1-9]\d{0,6}$/', $typed['pack_quantity'])) {
            $errors['pack_quantity'] = 'Enter a whole number, or leave it blank.';
        }
        foreach (['sizes' => 40, 'options' => 40] as $field => $max) {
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
        foreach (['category_id' => 'categories', 'material_id' => 'materials'] as $field => $table) {
            if ($typed[$field] !== '' && !\Oslo\Db::run($app->db, "SELECT 1 FROM $table WHERE id = ?", [(int) $typed[$field]])->fetchColumn()) {
                $errors[$field] = 'Choose one from the list.';
            }
        }
        $image = $existing['image_path'];
        $file = $req->files['image'] ?? null;
        if (!ImageStore::wasSent($file) && $image === '') {
            $errors['image'] = 'Choose a product image.';
        } elseif (ImageStore::wasSent($file) && !$errors) {
            try {
                $image = (new ImageStore($app->config->get('app.public')))->store($file, 'products');
            } catch (UploadError $e) {
                $errors['image'] = $e->getMessage();
            }
        }
        if ($errors) {
            return self::form($app, $typed + ['id' => $existing['id'], 'image_path' => $existing['image_path']], $errors, 422);
        }
        (new Products($app->db))->save($existing['id'] ? (int) $existing['id'] : null, [
            'name' => $typed['name'], 'short_description' => $typed['short_description'], 'published' => $typed['published'],
            'category_id' => $typed['category_id'] === '' ? null : (int) $typed['category_id'],
            'material_id' => $typed['material_id'] === '' ? null : (int) $typed['material_id'],
            'price_qar' => $typed['price'] === '' ? null : $typed['price'],
            'pack_quantity' => $typed['pack_quantity'] === '' ? null : (int) $typed['pack_quantity'],
            'sku' => $typed['sku'] ?: null, 'badge' => $typed['badge'] ?: null, 'image_path' => $image,
            'sizes' => self::lines($typed['sizes']), 'options' => self::lines($typed['options']), 'specs' => $specs,
            'related' => $typed['related'], 'types' => $typed['types'],
        ]);
        return Page::done($app, 'Product saved. The website shows the change now.', '/admin/products');
    }
}
