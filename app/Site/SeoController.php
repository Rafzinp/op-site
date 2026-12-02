<?php
namespace Oslo\Site;

use Oslo\Http\App;
use Oslo\Http\Response;

/** robots.txt and sitemap.xml, both built from what is published right now. */
final class SeoController
{
    public static function routes(App $app): void
    {
        $app->router->get('/robots.txt', self::robots(...));
        $app->router->get('/sitemap.xml', self::sitemap(...));
    }

    public static function robots(App $app): Response
    {
        $body = "User-agent: *\nDisallow: /admin\nDisallow: /api/\nDisallow: /search.html\nDisallow: /thank-you.html\nDisallow: /wishlist.html\n\nSitemap: " . $app->url('/sitemap.xml') . "\n";
        return new Response(200, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'public, max-age=3600'], $body);
    }

    public static function sitemap(App $app): Response
    {
        $hidden = [];
        foreach (Seo::overrides($app->db) as $path => $o) {
            if ($o['noindex']) {
                $hidden[$path] = true;
            }
        }
        $urls = [];
        foreach (array_keys(Seo::pages()) as $path) {
            if ($path === '/index.html' && !isset($hidden[$path])) {
                $urls[] = ['/', null];
            } elseif ($path !== '/index.html' && !in_array($path, Seo::NOINDEX, true) && !isset($hidden[$path])) {
                $urls[] = [$path, null];
            }
        }
        foreach ($app->db->query('SELECT slug, updated_at FROM products WHERE published = 1 AND deleted_at IS NULL ORDER BY slug')->fetchAll() as $p) {
            $path = '/product/' . $p['slug'];
            if (!isset($hidden[$path])) {
                $urls[] = [$path, gmdate('Y-m-d', strtotime($p['updated_at'] . ' UTC'))];
            }
        }
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($urls as [$path, $modified]) {
            $xml .= '<url><loc>' . htmlspecialchars($app->url($path), ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</loc>' . ($modified ? "<lastmod>$modified</lastmod>" : '') . "</url>\n";
        }
        return new Response(200, ['Content-Type' => 'application/xml; charset=utf-8', 'Cache-Control' => 'public, max-age=3600'], $xml . "</urlset>\n");
    }
}
