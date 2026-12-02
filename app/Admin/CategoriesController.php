<?php
namespace Oslo\Admin;

use Oslo\Data\Categories;
use Oslo\Data\Lookups;
use Oslo\Http\App;
use Oslo\Http\Request;
use Oslo\Http\Response;
use Oslo\Uploads\ImageStore;
use Oslo\Uploads\UploadError;

/** Product categories, plus the material and type lists used by the product filters. */
final class CategoriesController
{
    private const BLANK = ['id' => null, 'name' => '', 'image_path' => '', 'sort' => 0];

    public static function routes(App $app): void
    {
        $r = $app->router;
        $r->get('/admin/categories', fn (App $a) => self::index($a));
        $r->get('/admin/categories/new', fn (App $a) => self::form($a, self::BLANK));
        $r->post('/admin/categories/new', fn (App $a, Request $q) => self::save($a, $q, self::BLANK));
        $r->get('/admin/categories/{id}', fn (App $a, Request $q, array $p) => ($c = (new Categories($a->db))->find((int) $p['id']))
            ? self::form($a, $c) : $a->error($q, 404, 'Page not found.'));
        $r->post('/admin/categories/{id}', fn (App $a, Request $q, array $p) => ($c = (new Categories($a->db))->find((int) $p['id']))
            ? self::save($a, $q, $c) : $a->error($q, 404, 'Page not found.'));
        $r->post('/admin/categories/{id}/delete', function (App $a, Request $q, array $p) {
            try {
                (new Categories($a->db))->delete((int) $p['id']);
            } catch (\DomainException $e) {
                return self::index($a, $e->getMessage(), 422);
            }
            return Page::done($a, 'Category deleted.', '/admin/categories');
        });
        $r->get('/admin/lookups', fn (App $a) => self::lookups($a));
        $r->post('/admin/lookups/{list}', function (App $a, Request $q, array $p) {
            if (!isset(Lookups::TABLES[$p['list']])) {
                return $a->error($q, 404, 'Page not found.');
            }
            $name = $q->input('name');
            if ($name === '' || mb_strlen($name) > 80) {
                return self::lookups($a, 'Enter a name of up to 80 characters.', 422);
            }
            (new Lookups($a->db))->add($p['list'], $name);
            return Page::done($a, 'Added.', '/admin/lookups');
        });
        $r->post('/admin/lookups/{list}/{id}/delete', function (App $a, Request $q, array $p) {
            if (!isset(Lookups::TABLES[$p['list']])) {
                return $a->error($q, 404, 'Page not found.');
            }
            try {
                (new Lookups($a->db))->delete($p['list'], (int) $p['id']);
            } catch (\DomainException $e) {
                return self::lookups($a, $e->getMessage(), 422);
            }
            return Page::done($a, 'Deleted.', '/admin/lookups');
        });
    }

    private static function index(App $app, ?string $error = null, int $status = 200): Response
    {
        return Page::render($app, 'categories', ['categories' => (new Categories($app->db))->all(), 'error' => $error], 'Product categories', $status);
    }

    private static function lookups(App $app, ?string $error = null, int $status = 200): Response
    {
        $lists = [];
        foreach (Lookups::TABLES as $table => $label) {
            $lists[$table] = ['label' => $label, 'rows' => (new Lookups($app->db))->all($table)];
        }
        return Page::render($app, 'lookups', ['lists' => $lists, 'error' => $error], 'Materials & types', $status);
    }

    private static function form(App $app, array $category, array $errors = [], int $status = 200): Response
    {
        return Page::render($app, 'category-edit', ['category' => $category, 'errors' => $errors], $category['id'] ? 'Edit category' : 'New category', $status);
    }

    private static function save(App $app, Request $req, array $category): Response
    {
        $data = ['name' => $req->input('name'), 'sort' => (int) $req->input('sort'), 'image_path' => $category['image_path']];
        $errors = [];
        if ($data['name'] === '' || mb_strlen($data['name']) > 100) {
            $errors['name'] = 'Enter a name of up to 100 characters.';
        }
        $file = $req->files['image'] ?? null;
        if (!ImageStore::wasSent($file) && $data['image_path'] === '') {
            $errors['image'] = 'Choose a tile image.';
        } elseif (ImageStore::wasSent($file) && !$errors) {
            try {
                $data['image_path'] = (new ImageStore($app->config->get('app.public')))->store($file, 'categories');
                (new \Oslo\Data\Media($app->db))->addImageFile($app->config->get('app.public'), $data['image_path'], (string) ($file['name'] ?? ''));
            } catch (UploadError $e) {
                $errors['image'] = $e->getMessage();
            }
        }
        if ($errors) {
            return self::form($app, $data + $category + [], $errors, 422);
        }
        (new Categories($app->db))->save($category['id'] ? (int) $category['id'] : null, $data);
        return Page::done($app, 'Category saved.', '/admin/categories');
    }
}
