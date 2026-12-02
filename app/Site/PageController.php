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
