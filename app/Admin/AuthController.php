<?php
namespace Oslo\Admin;

use Oslo\Data\Admins;
use Oslo\Http\App;
use Oslo\Http\Request;
use Oslo\Http\Response;
use Oslo\Mail\Message;
use Oslo\Security\AdminAuth;
use Oslo\Security\RateLimiter;
use Oslo\Security\Tokens;

final class AuthController
{
    public static function routes(App $app): void
    {
        $r = $app->router;
        $r->get('/admin/login', fn (App $a) => Page::render($a, 'login', ['email' => '', 'error' => null], 'Sign in'));
        $r->post('/admin/login', self::login(...));
        $r->post('/admin/logout', function (App $a) {
            (new AdminAuth($a))->logout();
            return Response::redirect('/admin/login', 303);
        });
        $r->get('/admin/forgot', fn (App $a) => Page::render($a, 'forgot', ['sent' => false], 'Reset your password'));
        $r->post('/admin/forgot', self::forgot(...));
        $r->get('/admin/set-password', self::showSetPassword(...));
        $r->post('/admin/set-password', self::setPassword(...));
        $r->get('/admin/setup', self::showSetup(...));
        $r->post('/admin/setup', self::setup(...));
    }

    public static function login(App $app, Request $req): Response
    {
        $email = $req->input('email');
        if ((new AdminAuth($app))->attempt($email, (string) ($req->post['password'] ?? ''), $req->ip())) {
            return Response::redirect('/admin', 303);
        }
        return Page::render($app, 'login', ['email' => $email, 'error' => 'Those details did not work. After several attempts, wait 15 minutes.'], 'Sign in', 422);
    }

    public static function forgot(App $app, Request $req): Response
    {
        $email = Admins::normalize($req->input('email'));
        if ((new RateLimiter($app->db))->hit('admin-link', $email, 3, 3600)) {
            $user = (new Admins($app->db))->byEmail($email);
            if ($user && $user['active']) {
                $token = (new Tokens($app->db))->issue('reset', (int) $user['id'], 3600);
                $app->mail(new Message($user['email'], 'Reset your oslopack admin password',
                    "Set a new password with this link. It works once and expires in 60 minutes.\n\n"
                    . $app->url('/admin/set-password?token=' . $token) . "\n\nIf you did not ask for this, ignore this email.", null, 'admin-reset'));
            }
        }
        // the same reply whether or not the address is known
        return Page::render($app, 'forgot', ['sent' => true], 'Reset your password');
    }

    private static function expired(App $app): Response
    {
        return Page::render($app, 'link-expired', [], 'Link expired', 410);
    }

    private static function subject(Tokens $tokens, string $token): ?array
    {
        foreach (['reset', 'invite'] as $purpose) {
            if (($id = $tokens->peek($purpose, $token)) !== null) {
                return [$purpose, $id];
            }
        }
        return null;
    }

    public static function showSetPassword(App $app, Request $req): Response
    {
        $token = $req->param('token');
        return self::subject(new Tokens($app->db), $token)
            ? Page::render($app, 'set-password', ['token' => $token, 'error' => null], 'Set your password')
            : self::expired($app);
    }

    public static function setPassword(App $app, Request $req): Response
    {
        $tokens = new Tokens($app->db);
        $token = $req->input('token');
        $found = self::subject($tokens, $token);
        if (!$found) {
            return self::expired($app);
        }
        $password = (string) ($req->post['password'] ?? '');
        if (mb_strlen($password) < AdminAuth::MIN_PASSWORD) {
            return Page::render($app, 'set-password', ['token' => $token, 'error' => 'Use at least 12 characters.'], 'Set your password', 422);
        }
        if ($tokens->consume($found[0], $token) === null) {
            return self::expired($app);
        }
        (new Admins($app->db))->setPassword($found[1], $password);
        $tokens->revoke('reset', $found[1]);
        $tokens->revoke('invite', $found[1]);
        (new AdminAuth($app))->logout();
        return Page::done($app, 'Password saved. Sign in with it now.', '/admin/login');
    }

    private static function setupOpen(App $app, string $key): bool
    {
        $token = (string) $app->config->get('app.setup_token', '');
        return strlen($token) >= 16 && hash_equals($token, $key) && (new Admins($app->db))->count() === 0;
    }

    public static function showSetup(App $app, Request $req): Response
    {
        return self::setupOpen($app, $req->param('key'))
            ? Page::render($app, 'setup', ['key' => $req->param('key'), 'values' => ['name' => '', 'email' => ''], 'errors' => []], 'Create the first admin')
            : $app->error($req, 404, 'Page not found.');
    }

    public static function setup(App $app, Request $req): Response
    {
        if (!self::setupOpen($app, $req->input('key'))) {
            return $app->error($req, 404, 'Page not found.');
        }
        $values = ['name' => $req->input('name'), 'email' => $req->input('email')];
        $password = (string) ($req->post['password'] ?? '');
        $errors = UsersController::validate($values);
        if (mb_strlen($password) < AdminAuth::MIN_PASSWORD) {
            $errors['password'] = 'Use at least 12 characters.';
        }
        if ($errors) {
            return Page::render($app, 'setup', ['key' => $req->input('key'), 'values' => $values, 'errors' => $errors], 'Create the first admin', 422);
        }
        (new Admins($app->db))->create($values['name'], $values['email'], $password);
        return Page::done($app, 'Admin created. Sign in now, then clear setup_token in config.php.', '/admin/login');
    }
}
