<?php
namespace Oslo\Admin;

use Oslo\Data\Enquiries;
use Oslo\Http\App;
use Oslo\Http\Request;
use Oslo\Http\Response;

/** One inbox for quote requests and contact messages. */
final class EnquiriesController
{
    public static function routes(App $app): void
    {
        $r = $app->router;
        $r->get('/admin/enquiries', self::index(...));
        $r->get('/admin/enquiries/export', self::export(...));
        $r->post('/admin/enquiries/{kind}/{id}/{action}', self::change(...));
    }

    /** @return array{0: string, 1: string, 2: string} state, kind, search */
    private static function filters(Request $req): array
    {
        $state = array_key_exists($req->param('state'), Enquiries::STATES) ? $req->param('state') : 'all';
        $kind = array_key_exists($req->param('kind'), Enquiries::KINDS) ? $req->param('kind') : '';
        return [$state, $kind, mb_substr($req->param('q'), 0, 100)];
    }

    private static function index(App $app, Request $req): Response
    {
        [$state, $kind, $q] = self::filters($req);
        $enquiries = new Enquiries($app->db);
        return Page::render($app, 'enquiries', $enquiries->page($state, $kind, $q, (int) $req->param('page')) + [
            'state' => $state, 'kind' => $kind, 'q' => $q, 'counts' => $enquiries->counts($kind, $q),
        ], 'Enquiries');
    }

    private static function export(App $app, Request $req): Response
    {
        [$state, $kind, $q] = self::filters($req);
        $rows = [['Type', 'Reference', 'Name', 'Email', 'Phone', 'Details', 'State', 'Received (UTC)', 'Estimate (QAR)', 'Address']];
        foreach ((new Enquiries($app->db))->all($state, $kind, $q) as $e) {
            $rows[] = [Enquiries::KINDS[$e['kind']], $e['ref'], $e['name'], $e['email'], $e['phone'], $e['detail'], Enquiries::STATES[$e['state']], $e['created_at'], $e['amount'], $app->url(Enquiries::url($e['kind'], (int) $e['id']))];
        }
        return new Response(200, ['Content-Type' => 'text/csv; charset=utf-8', 'Content-Disposition' => 'attachment; filename="enquiries-' . gmdate('Y-m-d') . '.csv"', 'Cache-Control' => 'no-store'], csv_encode($rows));
    }

    private static function change(App $app, Request $req, array $p): Response
    {
        $enquiries = new Enquiries($app->db);
        $id = (int) $p['id'];
        $found = match ([$p['kind'], $p['action']]) {
            ['quote', 'archive'], ['message', 'archive'] => $enquiries->archive($p['kind'], $id, true),
            ['quote', 'unarchive'], ['message', 'unarchive'] => $enquiries->archive($p['kind'], $id, false),
            ['message', 'replied'] => $enquiries->markReplied($id),
            default => null,
        };
        if ($found === null || $found === false) {
            return $app->error($req, 404, 'Page not found.');
        }
        $back = $req->input('back');
        return Page::done($app, 'Updated.', str_starts_with($back, '/admin/enquiries') ? $back : '/admin/enquiries');
    }
}
