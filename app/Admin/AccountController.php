<?php
namespace Oslo\Admin;

use Oslo\Data\Admins;
use Oslo\Http\App;
use Oslo\Http\Request;
use Oslo\Http\Response;
use Oslo\Security\AdminAuth;
use Oslo\Security\RateLimiter;
use Oslo\Security\Tokens;

/** The signed-in person's own password and sessions. */
final class AccountController
{
    public static function routes(App $app): void
    {
        $app->router->get('/admin/account', fn (App $a) => self::show($a));
        $app->router->post('/admin/account/password', self::password(...));
        $app->router->post('/admin/account/signout-others', function (App $a) {
            $admins = new Admins($a->db);
            $id = (int) (new AdminAuth($a))->user()['id'];
            $admins->bumpVersion($id);
            (new AdminAuth($a))->establish($admins->find($id));
            return Page::done($a, 'Other devices are signed out.', '/admin/account');
        });
    }

    private static function show(App $app, array $errors = [], int $status = 200): Response
    {
        return Page::render($app, 'account', ['me' => (new AdminAuth($app))->user(), 'errors' => $errors], 'My account', $status);
    }

    public static function password(App $app, Request $req): Response
    {
        $auth = new AdminAuth($app);
        $me = $auth->user();
        $limiter = new RateLimiter($app->db);
        if (!$limiter->hit('admin-password', (string) $me['id'], 5, 900)) {
            return self::show($app, ['current' => 'Too many attempts. Wait 15 minutes.'], 422);
        }
        $errors = [];
        if (!password_verify((string) ($req->post['current'] ?? ''), $me['password_hash'])) {
            $errors['current'] = 'That is not your current password.';
        }
        $new = (string) ($req->post['password'] ?? '');
        if (mb_strlen($new) < AdminAuth::MIN_PASSWORD) {
            $errors['password'] = 'Use at least 12 characters.';
        }
        if ($errors) {
            return self::show($app, $errors, 422);
        }
        $limiter->clear('admin-password', (string) $me['id']);
        $admins = new Admins($app->db);
        $admins->setPassword((int) $me['id'], $new);
        (new Tokens($app->db))->revoke('reset', (int) $me['id']);
        $auth->establish($admins->find((int) $me['id']));
        return Page::done($app, 'Password changed. Other devices are signed out.', '/admin/account');
    }
}
