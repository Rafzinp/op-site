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
        $app->router->post('/admin/account/signout-others', self::signOutOthers(...));
    }

    /** Checks the "current password" field, with a limit on guesses. Null means it was right. */
    private static function wrongPassword(App $app, Request $req, array $me): ?string
    {
        $limiter = new RateLimiter($app->db);
        if (!$limiter->hit('admin-password', (string) $me['id'], 5, 900)) {
            return 'Too many attempts. Wait 15 minutes.';
        }
        if (!password_verify((string) ($req->post['current'] ?? ''), $me['password_hash'])) {
            return 'That is not your current password.';
        }
        $limiter->clear('admin-password', (string) $me['id']);
        return null;
    }

    /** Asks for the password so that a borrowed session cannot sign the owner out. */
    public static function signOutOthers(App $app, Request $req): Response
    {
        $auth = new AdminAuth($app);
        $me = $auth->user();
        if ($problem = self::wrongPassword($app, $req, $me)) {
            return self::show($app, ['others' => $problem], 422);
        }
        $admins = new Admins($app->db);
        $admins->bumpVersion((int) $me['id']);
        $auth->renew($admins->find((int) $me['id']));
        return Page::done($app, 'Other devices are signed out.', '/admin/account');
    }

    private static function show(App $app, array $errors = [], int $status = 200): Response
    {
        return Page::render($app, 'account', ['me' => (new AdminAuth($app))->user(), 'errors' => $errors], 'My account', $status);
    }

    public static function password(App $app, Request $req): Response
    {
        $auth = new AdminAuth($app);
        $me = $auth->user();
        $errors = [];
        if ($problem = self::wrongPassword($app, $req, $me)) {
            $errors['current'] = $problem;
        }
        $new = (string) ($req->post['password'] ?? '');
        if (mb_strlen($new) < AdminAuth::MIN_PASSWORD) {
            $errors['password'] = 'Use at least 12 characters.';
        }
        if ($errors) {
            return self::show($app, $errors, 422);
        }
        $admins = new Admins($app->db);
        $admins->setPassword((int) $me['id'], $new);
        (new Tokens($app->db))->revoke('reset', (int) $me['id']);
        $auth->renew($admins->find((int) $me['id']));
        return Page::done($app, 'Password changed. Other devices are signed out.', '/admin/account');
    }
}
