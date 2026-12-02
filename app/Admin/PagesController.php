<?php
namespace Oslo\Admin;

use Oslo\Data\Settings;
use Oslo\Http\App;
use Oslo\Site\Seo;

/** The site's pages with how ready each is for search, and links to the editors. */
final class PagesController
{
    public static function routes(App $app): void
    {
        $app->router->get('/admin/pages', function (App $a) {
            $overrides = Seo::overrides($a->db);
            $hasDefaultImage = (new Settings($a->db))->get('seo.default_image') !== '';
            $rows = [];
            foreach (Seo::pages() as $path => $page) {
                $o = $overrides[$path] ?? null;
                $title = $o && $o['title'] !== '' ? $o['title'] : $page['title'];
                $description = $o && $o['description'] !== '' ? $o['description'] : $page['description'];
                $indexable = !($o['noindex'] ?? false) && !in_array($path, Seo::NOINDEX, true);
                $checks = Seo::checks($title, $description, ($o['image'] ?? '') !== '' || $hasDefaultImage, $indexable);
                $rows[] = ['path' => $path, 'label' => $path === '/index.html' ? 'Home' : Seo::plain($page['title']), 'template' => $page['template'],
                    'indexable' => $indexable, 'score' => count(array_filter(array_column($checks, 1))), 'of' => count($checks), 'view' => Seo::canonicalPath($path)];
            }
            return Page::render($a, 'pages', ['rows' => $rows], 'Pages');
        });
    }
}
