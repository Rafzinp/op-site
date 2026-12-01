<?php
namespace Oslo\Site;

use Oslo\Http\App;
use Oslo\Http\Request;
use Oslo\Http\Response;
use Oslo\Security\FormGuard;
use Oslo\Service\QuoteService;

final class QuoteController
{
    public static function routes(App $app): void
    {
        $app->router->get('/api/token', static fn (App $a): Response => Response::json(['token' => \Oslo\Security\Csrf::token($a->session)]));
        $app->router->post('/api/quote', static fn (App $a, Request $r): Response => (new QuoteService($a))->submit($r));
    }
}
