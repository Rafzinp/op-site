<?php
namespace Oslo\Admin;

use Oslo\Data\Redirects;
use Oslo\Http\App;
use Oslo\Http\Request;
use Oslo\Http\Response;

/** Old address -> new address, and the list of addresses visitors asked for that do not exist. */
final class RedirectsController
{
    public static function routes(App $app): void
    {
        $r = $app->router;
        $r->get('/admin/redirects', self::index(...));
        $r->get('/admin/redirects/new', fn (App $a, Request $q) => self::form($a, ['from' => $q->param('from'), 'to' => '', 'code' => 301]));
        $r->post('/admin/redirects/new', self::save(...));
        $r->post('/admin/redirects/404/dismiss', function (App $a, Request $q) {
            (new Redirects($a->db))->dismiss($q->input('path'));
            return Page::done($a, 'Removed from the list.', '/admin/redirects?tab=404');
        });
        $r->post('/admin/redirects/{id}/delete', function (App $a, Request $q, array $p) {
            (new Redirects($a->db))->delete((int) $p['id']);
            return Page::done($a, 'Redirect removed. The old address now shows "not found".', '/admin/redirects');
        });
    }

    private static function index(App $app, Request $req): Response
    {
        $repo = new Redirects($app->db);
        return Page::render($app, 'redirects', [
            'tab' => $req->param('tab') === '404' ? '404' : 'redirects',
            'redirects' => $repo->all(), 'misses' => $repo->misses(), 'missCount' => $repo->missCount(),
        ], 'Redirects');
    }

    private static function form(App $app, array $values, array $errors = [], int $status = 200): Response
    {
        return Page::render($app, 'redirect-new', ['values' => $values, 'errors' => $errors], 'Add redirect', $status);
    }

    private static function save(App $app, Request $req): Response
    {
        $values = ['from' => $req->input('from'), 'to' => $req->input('to'), 'code' => (int) $req->input('code')];
        $repo = new Redirects($app->db);
        if ($errors = $repo->validate($values['from'], $values['to'], $values['code'])) {
            return self::form($app, $values, $errors, 422);
        }
        $repo->add($values['from'], $values['to'], $values['code']);
        return Page::done($app, 'Redirect saved. It works now.', '/admin/redirects');
    }
}
