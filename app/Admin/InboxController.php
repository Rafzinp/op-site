<?php
namespace Oslo\Admin;

use Oslo\Data\Messages;
use Oslo\Data\Quotes;
use Oslo\Http\App;
use Oslo\Http\Request;
use Oslo\Http\Response;
use Oslo\Mail\Outbox;
use Oslo\Uploads\ArtworkStore;

/** Dashboard, quote requests and contact messages. */
final class InboxController
{
    public static function routes(App $app): void
    {
        $r = $app->router;
        $r->get('/admin', self::dashboard(...));
        $r->post('/admin/mail/retry', function (App $a) {
            (new Outbox($a->db))->retryFailed();
            $a->deferMail();
            return Page::done($a, 'Trying those emails again.', '/admin');
        });
        $r->get('/admin/quotes', fn (App $a, Request $q) => Page::render($a, 'quotes', [
            'quotes' => (new Quotes($a->db))->list($q->param('status') ?: null, $q->param('q')), 'status' => $q->param('status'), 'q' => $q->param('q')], 'Quote requests'));
        $r->get('/admin/quotes/{id}', fn (App $a, Request $q, array $p) => self::quote($a, $q, (int) $p['id']));
        $r->post('/admin/quotes/{id}', self::updateQuote(...));
        $r->get('/admin/quotes/{id}/artwork', self::artwork(...));
        $r->post('/admin/quotes/{id}/delete', function (App $a, Request $q, array $p) {
            $quotes = new Quotes($a->db);
            $quote = $quotes->find((int) $p['id']);
            if (!$quote) {
                return $a->error($q, 404, 'Page not found.');
            }
            $quotes->delete((int) $p['id']);
            (new ArtworkStore($a->config->get('app.storage')))->delete($quote['artwork_path']);
            return Page::done($a, "Request {$quote['reference']} deleted.", '/admin/quotes');
        });
        $r->get('/admin/messages', fn (App $a, Request $q) => Page::render($a, 'messages', [
            'messages' => (new Messages($a->db))->list($q->param('unread') === '1', $q->param('q')), 'unread' => $q->param('unread') === '1', 'q' => $q->param('q')], 'Contact messages'));
        $r->get('/admin/messages/{id}', function (App $a, Request $q, array $p) {
            $messages = new Messages($a->db);
            $message = $messages->find((int) $p['id']);
            if (!$message) {
                return $a->error($q, 404, 'Page not found.');
            }
            $messages->markRead((int) $p['id'], true);
            return Page::render($a, 'message', ['m' => $message], 'Message');
        });
        $r->post('/admin/messages/{id}/read', function (App $a, Request $q, array $p) {
            (new Messages($a->db))->markRead((int) $p['id'], $q->input('read') === '1');
            return Page::done($a, 'Updated.', '/admin/messages');
        });
        $r->post('/admin/messages/{id}/delete', function (App $a, Request $q, array $p) {
            (new Messages($a->db))->delete((int) $p['id']);
            return Page::done($a, 'Message deleted.', '/admin/messages');
        });
    }

    public static function dashboard(App $app): Response
    {
        $app->deferMail();   // the fallback for hosts without cron
        $perDay = [];
        foreach (['quote_requests', 'contact_messages'] as $table) {
            foreach ($app->db->query("SELECT DATE(created_at) AS d, COUNT(*) AS n FROM $table WHERE created_at >= UTC_DATE() - INTERVAL 13 DAY GROUP BY d")->fetchAll() as $row) {
                $perDay[$row['d']] = ($perDay[$row['d']] ?? 0) + (int) $row['n'];
            }
        }
        $dates = $counts = [];
        for ($i = 13; $i >= 0; $i--) {
            $day = gmdate('Y-m-d', $app->time() - $i * 86400);
            $dates[] = $day;
            $counts[] = $perDay[$day] ?? 0;
        }
        return Page::render($app, 'dashboard', [
            'pending' => (new Quotes($app->db))->countByStatus('Pending'),
            'unread' => (new Messages($app->db))->unreadCount(),
            'failed' => (new Outbox($app->db))->failedCount(),
            'products' => (int) $app->db->query('SELECT COUNT(*) FROM products')->fetchColumn(),
            'pages' => count(\Oslo\Site\Seo::pages()) + count((new \Oslo\Data\SitePages($app->db))->published()),
            'users' => (new \Oslo\Data\Admins($app->db))->count(),
            'dates' => $dates, 'counts' => $counts,
            'activity' => array_slice((new \Oslo\Data\Activity($app->db))->page(1), 0, 8),
        ], 'Dashboard');
    }

    private static function quote(App $app, Request $req, int $id, array $errors = [], int $status = 200): Response
    {
        $quote = (new Quotes($app->db))->find($id);
        return $quote
            ? Page::render($app, 'quote', ['quote' => $quote, 'errors' => $errors], 'Request ' . $quote['reference'], $status)
            : $app->error($req, 404, 'Page not found.');
    }

    public static function updateQuote(App $app, Request $req, array $params): Response
    {
        $id = (int) $params['id'];
        $quotes = new Quotes($app->db);
        if (!$quotes->find($id)) {
            return $app->error($req, 404, 'Page not found.');
        }
        $status = $req->input('status');
        $total = $req->input('quoted_total');
        $errors = [];
        if (!in_array($status, Quotes::STATUSES, true)) {
            $errors['status'] = 'Choose a status.';
        }
        if ($total !== '' && !preg_match('/^\d{1,9}(\.\d{1,2})?$/', $total)) {
            $errors['quoted_total'] = 'Enter an amount such as 1500 or 1500.50, or leave it blank.';
        }
        if ($errors) {
            return self::quote($app, $req, $id, $errors, 422);
        }
        $quotes->setStatus($id, $status);
        $quotes->setQuotedTotal($id, $total === '' ? null : (float) $total);
        return Page::done($app, 'Request updated.', "/admin/quotes/$id");
    }

    /** The only way artwork leaves the private folder; the admin guard in App runs first. */
    public static function artwork(App $app, Request $req, array $params): Response
    {
        $quote = (new Quotes($app->db))->find((int) $params['id']);
        $store = new ArtworkStore($app->config->get('app.storage'));
        if (!$quote || !$quote['artwork_path'] || !is_file($path = $store->path($quote['artwork_path']))) {
            return $app->error($req, 404, 'Page not found.');
        }
        $name = preg_replace('/[^A-Za-z0-9._ -]+/', '_', $quote['artwork_name'] ?: 'artwork');
        return new Response(200, [
            'Content-Type' => 'application/octet-stream', 'Content-Length' => (string) filesize($path), 'Cache-Control' => 'no-store',
            'Content-Disposition' => 'attachment; filename="' . $name . '"',
        ], '', $path);
    }
}
