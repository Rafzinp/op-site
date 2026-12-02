<?php
namespace Oslo\Admin;

use Oslo\Db;
use Oslo\Http\App;
use Oslo\Http\Request;
use Oslo\Http\Response;
use Oslo\Site\Seo;

/** Page title, description, link-preview image and "hide from Google" for every page and product. */
final class SeoController
{
    public static function routes(App $app): void
    {
        $app->router->get('/admin/seo', self::index(...));
        $app->router->get('/admin/seo/edit', self::edit(...));
        $app->router->post('/admin/seo/edit', self::save(...));
    }

    private static function index(App $app): Response
    {
        return Page::render($app, 'seo', ['entries' => Seo::entries($app->db), 'overrides' => Seo::overrides($app->db)], 'Page SEO');
    }

    private static function edit(App $app, Request $req): Response
    {
        $path = $req->param('path');
        $entries = Seo::entries($app->db);
        if (!isset($entries[$path])) {
            return $app->error($req, 404, 'Page not found.');
        }
        $o = Seo::overrides($app->db)[$path] ?? ['title' => '', 'description' => '', 'image' => '', 'noindex' => false];
        return self::form($app, $path, $entries[$path], $o);
    }

    private static function form(App $app, string $path, array $entry, array $values, array $errors = [], int $status = 200): Response
    {
        $s = new \Oslo\Data\Settings($app->db);
        $checks = Seo::checks($values['title'] !== '' ? $values['title'] : $entry['title'], $values['description'] !== '' ? $values['description'] : $entry['description'],
            $values['image'] !== '' || $s->get('seo.default_image') !== '', !$values['noindex'] && !$entry['noindex']);
        return Page::render($app, 'seo-edit', ['path' => $path, 'entry' => $entry, 'values' => $values, 'errors' => $errors, 'checks' => $checks], 'Edit SEO', $status);
    }

    private static function save(App $app, Request $req): Response
    {
        $path = $req->input('path');
        $entries = Seo::entries($app->db);
        if (!isset($entries[$path])) {
            return $app->error($req, 404, 'Page not found.');
        }
        $values = ['title' => $req->input('title'), 'description' => $req->input('description'), 'image' => $req->input('image'), 'noindex' => $req->input('noindex') === '1'];
        $errors = [];
        if (mb_strlen($values['title']) > 70) {
            $errors['title'] = 'Use 70 characters or fewer.';
        }
        if (mb_strlen($values['description']) > 300) {
            $errors['description'] = 'Use 300 characters or fewer.';
        }
        if ($values['image'] !== '' && !preg_match('#^(/(?![/\\\\])[^\s\\\\]*|https://[^\s\\\\]+)$#', $values['image'])) {
            $errors['image'] = 'Use a path such as /assets/img/cup.jpg, or a full https:// address.';
        }
        if ($errors) {
            return self::form($app, $path, $entries[$path], $values, $errors, 422);
        }
        Db::run($app->db, 'INSERT INTO seo_meta (path, title, description, image, noindex) VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE title = VALUES(title), description = VALUES(description), image = VALUES(image), noindex = VALUES(noindex)',
            [$path, $values['title'], $values['description'], $values['image'], (int) $values['noindex']]);
        Seo::tidy($app->db, $path);
        return Page::done($app, 'Saved. The website shows the change now.', '/admin/seo');
    }
}
