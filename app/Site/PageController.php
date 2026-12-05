<?php
namespace Oslo\Site;

use Oslo\Http\App;
use Oslo\Http\Response;

final class PageController
{
    public static function meta(string $path): array
    {
        static $pages;
        $pages ??= require dirname(__DIR__, 2) . '/templates/site/pages.php';
        $meta = $pages[$path];
        return $meta + ['search' => $path !== '/search.html', 'path' => $path];
    }

    /** A page written in the admin, at /<address>.html. Drafts show only to a signed-in admin, as a preview nobody can index. */
    public static function custom(App $app, \Oslo\Http\Request $request): ?Response
    {
        if ($request->method !== 'GET' || !preg_match('#^/([a-z0-9]+(?:-[a-z0-9]+)*)\.html$#', rtrim($request->path, '/'), $m)) {
            return null;
        }
        $page = (new \Oslo\Data\SitePages($app->db))->findBySlug($m[1]);
        if (!$page) {
            return null;
        }
        if (!$page['published'] && (new \Oslo\Security\AdminAuth($app))->user() === null) {
            return null;
        }
        return self::show($app, $page);
    }

    /** One page written in the admin; also used to preview it before saving. */
    public static function show(App $app, array $page): Response
    {
        $draft = !$page['published'];
        $title = $page['title'] . \Oslo\Site\Seo::SUFFIX;
        $response = Site::render($app, 'site/custom-page', ['page' => $page, 'html' => \Oslo\Site\Content::html($page['content']), 'draft' => $draft], [
            'title' => $title, 'description' => \Oslo\Site\Content::excerpt($page['content']), 'path' => "/{$page['slug']}.html",
            'css' => '/assets/css/pages/custom.css', 'force_noindex' => $draft,
        ]);
        if ($draft) {
            $response->headers['Cache-Control'] = 'no-store';
        }
        return $response;
    }

    public static function routes(App $app): void
    {
        $pages = require dirname(__DIR__, 2) . '/templates/site/pages.php';
        foreach (array_keys($pages) as $path) {
            $show = static fn (App $a): Response => Site::render($a, 'site/' . self::meta($path)['template'], [], self::meta($path));
            $app->router->get($path, $show);
            if ($path === '/index.html') {
                $app->router->get('/', $show);
            }
        }
        $app->router->get('/product.html', static fn (): Response => Response::redirect('/products.html', 301));
    }
}
