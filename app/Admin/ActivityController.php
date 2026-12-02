<?php
namespace Oslo\Admin;

use Oslo\Data\Activity;
use Oslo\Http\App;
use Oslo\Http\Request;
use Oslo\Http\Response;

/** Who changed what, and when. */
final class ActivityController
{
    public static function routes(App $app): void
    {
        $app->router->get('/admin/activity', self::index(...));
    }

    private static function index(App $app, Request $req): Response
    {
        $log = new Activity($app->db);
        $total = $log->count();
        $pages = max(1, (int) ceil($total / Activity::PER_PAGE));
        $page = min($pages, max(1, (int) $req->param('page')));
        return Page::render($app, 'activity', ['rows' => $log->page($page), 'page' => $page, 'pages' => $pages, 'total' => $total], 'Activity log');
    }
}
