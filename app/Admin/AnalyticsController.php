<?php
namespace Oslo\Admin;

use Oslo\Google\Analytics;
use Oslo\Google\Connection;
use Oslo\Google\GoogleError;
use Oslo\Http\App;
use Oslo\Http\Request;
use Oslo\Http\Response;

/** Visitors and page views from Google Analytics 4. */
final class AnalyticsController
{
    public static function routes(App $app): void
    {
        $app->router->get('/admin/analytics', self::show(...));
        $app->router->post('/admin/analytics/refresh', fn (App $a, Request $r) => Page::done($a, 'Asked Google for the latest numbers.', '/admin/analytics?days=' . self::days($r->input('days')) . '&fresh=1'));
    }

    private static function days(string $value): int
    {
        return in_array((int) $value, Analytics::RANGES, true) ? (int) $value : 28;
    }

    private static function show(App $app, Request $req): Response
    {
        $connection = new Connection($app->db, $app->config);
        $days = self::days($req->param('days'));
        $view = ['days' => $days, 'ready' => $connection->analyticsReady(), 'report' => null, 'error' => null];
        if ($view['ready']) {
            try {
                $view['report'] = Analytics::report($app, $connection->property(), $days, $req->param('fresh') === '1');
            } catch (GoogleError $e) {
                $view['error'] = $e->getMessage();
            }
        }
        return Page::render($app, 'analytics', $view, 'Analytics');
    }
}
