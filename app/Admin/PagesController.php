<?php
namespace Oslo\Admin;

use Oslo\Data\Redirects;
use Oslo\Data\Settings;
use Oslo\Data\SitePages;
use Oslo\Db;
use Oslo\Http\App;
use Oslo\Http\Request;
use Oslo\Http\Response;
use Oslo\Site\Content;
use Oslo\Site\Seo;

/** The website's pages: the built-in ones with their search readiness, and the pages written here. */
final class PagesController
{
    public static function routes(App $app): void
    {
        $r = $app->router;
        $r->get('/admin/pages', self::index(...));
        $r->get('/admin/page-content', self::editBuiltIn(...));
        $r->post('/admin/page-content', self::saveBuiltIn(...));
        $r->get('/admin/pages/new', fn (App $a) => self::form($a, ['id' => null, 'slug' => '', 'title' => '', 'content' => '', 'published' => 1, 'meta_title' => '', 'meta_description' => '']));
        $r->post('/admin/pages/new', fn (App $a, Request $q) => self::save($a, $q, null));
        $r->get('/admin/pages/{id}', fn (App $a, Request $q, array $p) => ($page = (new SitePages($a->db))->find((int) $p['id']))
            ? self::form($a, self::withSeo($a, $page)) : $a->error($q, 404, 'Page not found.'));
        $r->post('/admin/pages/{id}', fn (App $a, Request $q, array $p) => ($page = (new SitePages($a->db))->find((int) $p['id']))
            ? self::save($a, $q, $page) : $a->error($q, 404, 'Page not found.'));
        foreach (['trash', 'restore', 'delete'] as $action) {
            $r->post("/admin/pages/{id}/$action", fn (App $a, Request $q, array $p) => self::change($a, $q, (int) $p['id'], $action));
        }
    }

    private static function index(App $app, Request $req): Response
    {
        $pages = new SitePages($app->db);
        $status = array_key_exists($req->param('status'), SitePages::STATUSES) ? $req->param('status') : 'all';
        $q = mb_substr($req->param('q'), 0, 100);
        $overrides = Seo::overrides($app->db);
        $hasDefaultImage = (new Settings($app->db))->get('seo.default_image') !== '';
        $builtIn = [];
        $edited = (new \Oslo\Data\PageContent($app->db))->edited();
        if (in_array($status, ['all', 'published'], true)) {
            foreach (Seo::pages() as $path => $page) {
                $label = $path === '/index.html' ? 'Home' : Seo::plain($page['title']);
                if ($q !== '' && mb_stripos($label . ' ' . $path, $q) === false) {
                    continue;
                }
                $o = $overrides[$path] ?? null;
                $indexable = !($o['noindex'] ?? false) && !in_array($path, Seo::NOINDEX, true);
                $checks = Seo::checks($o && $o['title'] !== '' ? $o['title'] : $page['title'], $o && $o['description'] !== '' ? $o['description'] : $page['description'], ($o['image'] ?? '') !== '' || $hasDefaultImage, $indexable);
                $builtIn[] = ['edited' => isset($edited[$path]), 'path' => $path, 'label' => $label, 'template' => $page['template'], 'indexable' => $indexable, 'score' => count(array_filter(array_column($checks, 1))), 'of' => count($checks), 'view' => Seo::canonicalPath($path)];
            }
        }
        return Page::render($app, 'pages', $pages->page($status, $q, (int) $req->param('page')) + [
            'status' => $status, 'q' => $q, 'counts' => $pages->counts(), 'builtIn' => $builtIn,
        ], 'Pages');
    }

    /** A built-in page: text added above and below its design, plus how it appears in search. */
    private static function editBuiltIn(App $app, Request $req): Response
    {
        $path = $req->param('path');
        if (!isset(Seo::pages()[$path])) {
            return $app->error($req, 404, 'Page not found.');
        }
        $text = (new \Oslo\Data\PageContent($app->db))->get($path);
        $o = Seo::overrides($app->db)[$path] ?? ['title' => '', 'description' => '', 'image' => '', 'noindex' => false];
        return self::builtInForm($app, $path, $text + ['title' => $o['title'], 'description' => $o['description'], 'image' => $o['image'], 'noindex' => $o['noindex']]);
    }

    private static function builtInForm(App $app, string $path, array $values, array $errors = [], int $status = 200): Response
    {
        $page = Seo::pages()[$path];
        $checks = Seo::checks($values['title'] !== '' ? $values['title'] : $page['title'], $values['description'] !== '' ? $values['description'] : $page['description'],
            $values['image'] !== '' || (new Settings($app->db))->get('seo.default_image') !== '', !$values['noindex'] && !in_array($path, Seo::NOINDEX, true));
        return Page::render($app, 'page-content', ['path' => $path, 'page' => $page, 'label' => $path === '/index.html' ? 'Home' : Seo::plain($page['title']), 'v' => $values, 'errors' => $errors, 'checks' => $checks], 'Edit page', $status);
    }

    private static function saveBuiltIn(App $app, Request $req): Response
    {
        $path = $req->input('path');
        if (!isset(Seo::pages()[$path])) {
            return $app->error($req, 404, 'Page not found.');
        }
        $v = ['intro' => trim((string) ($req->post['intro'] ?? '')), 'extra' => trim((string) ($req->post['extra'] ?? '')), 'title' => $req->input('title'),
            'description' => $req->input('description'), 'image' => $req->input('image'), 'noindex' => $req->input('noindex') === '1'];
        $errors = [];
        foreach (['intro', 'extra'] as $field) {
            if (mb_strlen($v[$field]) > \Oslo\Data\PageContent::MAX) {
                $errors[$field] = 'Use ' . number_format(\Oslo\Data\PageContent::MAX) . ' characters or fewer.';
            }
        }
        if (mb_strlen($v['title']) > 70) {
            $errors['title'] = 'Use 70 characters or fewer.';
        }
        if (mb_strlen($v['description']) > 300) {
            $errors['description'] = 'Use 300 characters or fewer.';
        }
        if ($v['image'] !== '' && !preg_match('#^(/(?![/\\\\])[^\s\\\\]*|https://[^\s\\\\]+)$#', $v['image'])) {
            $errors['image'] = 'Use a path such as /uploads/media/…, or a full https:// address.';
        }
        if ($errors) {
            return self::builtInForm($app, $path, $v, $errors, 422);
        }
        (new \Oslo\Data\PageContent($app->db))->save($path, $v['intro'], $v['extra']);
        Db::run($app->db, 'INSERT INTO seo_meta (path, title, description, image, noindex) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE title = VALUES(title), description = VALUES(description), image = VALUES(image), noindex = VALUES(noindex)',
            [$path, $v['title'], $v['description'], $v['image'], (int) $v['noindex']]);
        Seo::tidy($app->db, $path);
        return Page::done($app, 'Saved. The website shows the change now.', '/admin/pages');
    }

    private static function withSeo(App $app, array $page): array
    {
        $o = Seo::overrides($app->db)["/{$page['slug']}.html"] ?? ['title' => '', 'description' => ''];
        return $page + ['meta_title' => $o['title'], 'meta_description' => $o['description']];
    }

    private static function form(App $app, array $values, array $errors = [], int $status = 200): Response
    {
        $title = $values['meta_title'] !== '' ? $values['meta_title'] : ($values['title'] !== '' ? $values['title'] . Seo::SUFFIX : '');
        $description = $values['meta_description'] !== '' ? $values['meta_description'] : Content::excerpt((string) $values['content']);
        $words = str_word_count(strip_tags((string) $values['content']));
        $checks = Seo::checks($title, $description, (new Settings($app->db))->get('seo.default_image') !== '', (bool) $values['published'], [
            ["The page has at least 150 words (now $words)", $words >= 150],
            ['The page has a heading (a line that starts with ##)', (bool) preg_match('/^#{2,3}\s+\S/m', (string) $values['content'])],
            ['The page links to another page', (bool) preg_match('/\[[^\]]+\]\([^)\s]+\)/', (string) $values['content'])],
        ]);
        return Page::render($app, 'page-edit', ['p' => $values, 'errors' => $errors, 'checks' => $checks], $values['id'] ? 'Edit page' : 'New page', $status);
    }

    private static function save(App $app, Request $req, ?array $existing): Response
    {
        $pages = new SitePages($app->db);
        $v = [
            'id' => $existing['id'] ?? null, 'title' => $req->input('title'), 'slug' => $req->input('slug'), 'published' => $req->input('published') === '1' ? 1 : 0,
            'content' => trim((string) ($req->post['content'] ?? '')), 'meta_title' => $req->input('meta_title'), 'meta_description' => $req->input('meta_description'),
            'deleted_at' => $existing['deleted_at'] ?? null,
        ];
        if ($v['slug'] === '' && $v['title'] !== '') {
            $v['slug'] = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower((string) iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $v['title']))), '-');
            $v['slug'] = substr($v['slug'], 0, 80);
        }
        $errors = [];
        if ($v['title'] === '') {
            $errors['title'] = 'Enter a title.';
        } elseif (mb_strlen($v['title']) > 160) {
            $errors['title'] = 'Use 160 characters or fewer.';
        }
        if ($problem = $pages->slugProblem($v['slug'], $existing ? (int) $existing['id'] : null)) {
            $errors['slug'] = $v['slug'] === '' ? 'Enter a title or an address.' : $problem;
        }
        if (mb_strlen($v['content']) > 60000) {
            $errors['content'] = 'Use 60,000 characters or fewer.';
        }
        if (mb_strlen($v['meta_title']) > 70) {
            $errors['meta_title'] = 'Use 70 characters or fewer.';
        }
        if (mb_strlen($v['meta_description']) > 300) {
            $errors['meta_description'] = 'Use 300 characters or fewer.';
        }
        if ($errors) {
            return self::form($app, $v, $errors, 422);
        }
        $id = $pages->save($existing ? (int) $existing['id'] : null, $v['slug'], $v['title'], $v['content'], (bool) $v['published']);
        if ($existing && $existing['slug'] !== $v['slug']) {
            (new Redirects($app->db))->addressMoved("/{$existing['slug']}.html", "/{$v['slug']}.html");
            (new \Oslo\Data\PageSections($app->db))->move("/{$existing['slug']}.html", "/{$v['slug']}.html");
        }
        $path = "/{$v['slug']}.html";
        Db::run($app->db, 'INSERT INTO seo_meta (path, title, description) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE title = VALUES(title), description = VALUES(description)', [$path, $v['meta_title'], $v['meta_description']]);
        Seo::tidy($app->db, $path);
        return Page::done($app, $v['published'] ? 'Page saved. It is on the website now.' : 'Draft saved. Visitors cannot see it yet.', '/admin/pages');
    }

    private static function change(App $app, Request $req, int $id, string $action): Response
    {
        $pages = new SitePages($app->db);
        if (!$pages->find($id)) {
            return $app->error($req, 404, 'Page not found.');
        }
        switch ($action) {
            case 'trash':
                $pages->trash($id);
                return Page::done($app, 'Moved to the trash. It is no longer on the website.', '/admin/pages');
            case 'restore':
                return Page::done($app, $pages->restore($id) ? 'Restored as a draft. Publish it when it is ready.' : 'It could not be restored because its address is used by something else now. Edit the address first.', '/admin/pages?status=trash');
            default:
                $pages->delete($id);
                return Page::done($app, 'Page deleted for good.', '/admin/pages?status=trash');
        }
    }
}
