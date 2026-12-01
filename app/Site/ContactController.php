<?php
namespace Oslo\Site;

use Oslo\Http\App;
use Oslo\Http\Request;
use Oslo\Http\Response;
use Oslo\Service\ContactService;

final class ContactController
{
    /** The session ran out while the visitor was typing: show the form again, filled in, with a new token. */
    public static function expired(App $app, Request $req): Response
    {
        $values = [];
        foreach (['name', 'email', 'company', 'topic', 'message', 'submission_key', 'started_at'] as $field) {
            $values[$field] = mb_scrub($req->input($field));
        }
        if (!\Oslo\Security\FormGuard::validKey($values['submission_key'])) {
            unset($values['submission_key'], $values['started_at']);
        }
        return Site::render($app, 'site/contact', ['sent' => false, 'values' => $values,
            'errors' => ['form' => 'Your session had expired. Your details are still here: Press Send again.']], PageController::meta('/contact.html'), 419);
    }

    public static function routes(App $app): void
    {
        $app->router->get('/contact.html', static fn (App $a, Request $r): Response =>
            Site::render($a, 'site/contact', ['sent' => $r->param('sent') === '1'], PageController::meta('/contact.html')));
        $app->router->post('/contact.html', static function (App $a, Request $r): Response {
            $result = (new ContactService($a))->submit($r);
            return $result['status'] === 303
                ? Response::redirect('/contact.html?sent=1', 303)
                : Site::render($a, 'site/contact', ['sent' => false, 'errors' => $result['errors'], 'values' => $result['values']], PageController::meta('/contact.html'), $result['status']);
        });
    }
}
