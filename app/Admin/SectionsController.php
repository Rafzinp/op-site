<?php
namespace Oslo\Admin;

use Oslo\Data\Media;
use Oslo\Data\PageSections;
use Oslo\Data\SitePages;
use Oslo\Http\App;
use Oslo\Http\Request;
use Oslo\Http\Response;
use Oslo\Site\PageController;
use Oslo\Site\Sections;
use Oslo\Site\Seo;

/** The sections of one page, and the preview of changes that are not saved yet. */
final class SectionsController
{
    public static function routes(App $app): void
    {
        $r = $app->router;
        $r->get('/admin/sections', self::edit(...));
        $r->post('/admin/sections', self::save(...));
        $r->post('/admin/preview/sections', function (App $a, Request $q) {
            $path = $q->input('path');
            return self::label($a, $path) === null ? $a->error($q, 404, 'Page not found.')
                : self::preview($a, $path, ['sections' => Sections::fromPost($path, $q->post['s'] ?? [])]);
        });
        $r->post('/admin/preview/page-content', function (App $a, Request $q) {
            $path = $q->input('path');
            return !isset(Seo::pages()[$path]) ? $a->error($q, 404, 'Page not found.')
                : self::preview($a, $path, ['text' => ['intro' => trim((string) ($q->post['intro'] ?? '')), 'extra' => trim((string) ($q->post['extra'] ?? ''))]]);
        });
        $r->post('/admin/preview/page', function (App $a, Request $q) {
            $saved = (new SitePages($a->db))->find((int) $q->input('id'));
            $slug = $saved['slug'] ?? 'preview';
            $a->preview = ['path' => "/$slug.html"];
            return PageController::show($a, ['slug' => $slug, 'title' => $q->input('title'), 'content' => trim((string) ($q->post['content'] ?? '')), 'published' => 1]);
        });
    }

    private static function preview(App $app, string $path, array $changes): Response
    {
        $app->preview = ['path' => $path] + $changes;
        if ($match = $app->router->match('GET', $path)) {
            return $match[0]($app, new Request('GET', $path), $match[1]);
        }
        return PageController::show($app, (new SitePages($app->db))->findBySlug(substr($path, 1, -5)));
    }

    /** The name of a page that can have sections, or null when there is no such page. */
    private static function label(App $app, string $path): ?string
    {
        if (isset(Seo::pages()[$path])) {
            return $path === '/index.html' ? 'Home' : Seo::plain(Seo::pages()[$path]['title']);
        }
        return preg_match('#^/([a-z0-9-]+)\.html$#', $path, $m) && ($page = (new SitePages($app->db))->findBySlug($m[1])) ? $page['title'] : null;
    }

    private static function edit(App $app, Request $req): Response
    {
        $path = $req->param('path');
        if (self::label($app, $path) === null) {
            return $app->error($req, 404, 'Page not found.');
        }
        $saved = (new PageSections($app->db))->all($path);
        return self::form($app, $path, $saved ?: ($path === '/index.html' ? Sections::homeDefaults() : []));
    }

    private static function form(App $app, string $path, array $sections, array $errors = [], int $status = 200, bool $unsaved = false): Response
    {
        $sections = array_values(array_filter($sections, static fn (array $s): bool => isset(Sections::types($path)[$s['type']])));
        $images = $app->db->query("SELECT path, name FROM media WHERE kind = 'image' ORDER BY id DESC LIMIT 200")->fetchAll();
        return Page::render($app, 'sections', [
            'path' => $path, 'label' => self::label($app, $path), 'sections' => $sections, 'types' => Sections::types($path),
            'errors' => $errors, 'unsaved' => $unsaved, 'images' => $images, 'builtIn' => isset(Seo::pages()[$path]),
        ], 'Page sections', $status);
    }

    private static function save(App $app, Request $req): Response
    {
        $path = $req->input('path');
        if (self::label($app, $path) === null) {
            return $app->error($req, 404, 'Page not found.');
        }
        $store = new PageSections($app->db);
        $back = '/admin/sections?path=' . rawurlencode($path);
        $sections = Sections::fromPost($path, $req->post['s'] ?? []);
        [$do, $at] = explode(':', $req->input('do') . ':');
        $at = (int) $at;
        if ($do === 'reset' && $path === '/index.html') {
            $store->delete($path);
            return Page::done($app, 'The original home page is back.', $back);
        }
        if ($do === 'save') {
            if ($errors = Sections::errors($path, $sections)) {
                return self::form($app, $path, $sections, $errors, 422);
            }
            $store->replace($path, $sections);
            return Page::done($app, 'Saved. The website shows the change now.', $back);
        }
        if (array_filter($sections, static fn (array $s): bool => !isset(Sections::types($path)[$s['type']]))) {
            return self::form($app, $path, [], ['form' => 'That kind of section cannot be used on this page.'], 422);
        }
        $other = $at + ($do === 'up' ? -1 : 1);
        if (($do === 'up' || $do === 'down') && isset($sections[$at], $sections[$other])) {
            [$sections[$at], $sections[$other]] = [$sections[$other], $sections[$at]];
        } elseif ($do === 'remove') {
            array_splice($sections, $at, 1);
        } elseif ($do === 'add' && isset(Sections::TYPES[$req->input('add')]) && count($sections) < Sections::MAX) {
            $sections[] = Sections::blank($req->input('add'));
        }
        return self::form($app, $path, $sections, [], 200, true);
    }
}
