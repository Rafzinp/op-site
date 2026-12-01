<?php
namespace Oslo\Site;

use Oslo\Http\App;
use Oslo\Http\Request;
use Oslo\Http\Response;
use Oslo\Service\ContactService;

final class ContactController
{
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
