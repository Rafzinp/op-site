<?php
namespace Oslo\Site;

use Oslo\Data\Settings;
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

    /** Crawlers that collect text to train AI models. Search and answer crawlers are not listed. */
    private const AI_TRAINING = ['GPTBot', 'ClaudeBot', 'anthropic-ai', 'Google-Extended', 'CCBot', 'Bytespider', 'Applebot-Extended', 'Meta-ExternalAgent', 'cohere-ai', 'Omgilibot'];

    public static function robots(App $app): Response
    {
        $s = (new Settings($app->db))->all();
        if (($s['seo.hide_site'] ?? '0') === '1') {
            $body = "User-agent: *\nDisallow: /\n";
        } else {
            $body = "User-agent: *\nDisallow: /admin\nDisallow: /api/\nDisallow: /search.html\nDisallow: /thank-you.html\nDisallow: /wishlist.html\n";
            if (($s['seo.ai_training'] ?? '1') === '0') {
                foreach (self::AI_TRAINING as $bot) {
                    $body .= "\nUser-agent: $bot\nDisallow: /\n";
                }
            }
            $extra = array_filter(array_map('trim', preg_split('/\R/', (string) ($s['seo.robots_extra'] ?? '')) ?: []));
            if ($extra) {
                $body .= "\n" . implode("\n", $extra) . "\n";
            }
            $body .= "\nSitemap: " . Seo::url($app, $s, '/sitemap.xml') . "\n";
        }
        return new Response(200, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'public, max-age=3600'], $body);
    }

    public static function sitemap(App $app): Response
    {
        $s = (new Settings($app->db))->all();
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
        foreach ((new \Oslo\Data\SitePages($app->db))->published() as $page) {
            if (!isset($hidden["/{$page['slug']}.html"])) {
                $urls[] = ["/{$page['slug']}.html", gmdate('Y-m-d', strtotime($page['updated_at'] . ' UTC'))];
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
            $xml .= '<url><loc>' . htmlspecialchars(Seo::url($app, $s, $path), ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</loc>' . ($modified ? "<lastmod>$modified</lastmod>" : '') . "</url>\n";
        }
        return new Response(200, ['Content-Type' => 'application/xml; charset=utf-8', 'Cache-Control' => 'public, max-age=3600'], $xml . "</urlset>\n");
    }
}
