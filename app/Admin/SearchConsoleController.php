<?php
namespace Oslo\Admin;

use Oslo\Google\Connection;
use Oslo\Google\GoogleError;
use Oslo\Google\SearchConsole;
use Oslo\Http\App;
use Oslo\Http\Request;
use Oslo\Http\Response;

/** How the site appears in Google Search. */
final class SearchConsoleController
{
    public static function routes(App $app): void
    {
        $app->router->get('/admin/search-console', self::show(...));
        $app->router->post('/admin/search-console/refresh', fn (App $a, Request $r) => Page::done($a, 'Asked Google for the latest numbers.', '/admin/search-console?days=' . self::days($r->input('days')) . '&fresh=1'));
    }

    private static function days(string $value): int
    {
        return in_array((int) $value, SearchConsole::RANGES, true) ? (int) $value : 28;
    }

    private static function show(App $app, Request $req): Response
    {
        $connection = new Connection($app->db, $app->config);
        $days = self::days($req->param('days'));
        $view = ['days' => $days, 'ready' => $connection->searchConsoleReady(), 'site' => $connection->searchConsoleSite(), 'report' => null, 'error' => null];
        if ($view['ready']) {
            try {
                $view['report'] = SearchConsole::report($app, $view['site'], $days, $req->param('fresh') === '1');
            } catch (GoogleError $e) {
                $view['error'] = $e->getMessage();
            }
        }
        return Page::render($app, 'search-console', $view, 'Search Console');
    }
}
