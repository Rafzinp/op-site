<?php
namespace Oslo\Admin;

use Oslo\Data\Admins;
use Oslo\Http\App;
use Oslo\Http\Request;
use Oslo\Http\Response;
use Oslo\Mail\Message;
use Oslo\Security\AdminAuth;
use Oslo\Security\Tokens;

final class UsersController
{
    public static function routes(App $app): void
    {
        $app->router->get('/admin/users', fn (App $a) => self::index($a));
        $app->router->post('/admin/users/invite', self::invite(...));
        $app->router->post('/admin/users/{id}/active', self::setActive(...));
    }

    public static function validate(array $values): array
    {
        $errors = [];
        if ($values['name'] === '' || mb_strlen($values['name']) > 80) {
            $errors['name'] = 'Enter a name of up to 80 characters.';
        }
        if (!filter_var($values['email'], FILTER_VALIDATE_EMAIL) || strlen($values['email']) > 190) {
            $errors['email'] = 'Enter a valid email address.';
        }
        return $errors;
    }

    private static function index(App $app, array $errors = [], array $values = ['name' => '', 'email' => ''], int $status = 200): Response
    {
        return Page::render($app, 'users', [
            'users' => (new Admins($app->db))->all(), 'me' => (new AdminAuth($app))->user(), 'errors' => $errors, 'values' => $values,
        ], 'Users', $status);
    }

    public static function invite(App $app, Request $req): Response
    {
        $values = ['name' => $req->input('name'), 'email' => $req->input('email')];
        $admins = new Admins($app->db);
        $errors = self::validate($values);
        $existing = $errors ? null : $admins->byEmail($values['email']);
        if ($existing && $existing['password_hash'] !== '') {
            $errors['email'] = 'That person already has an account.';
        }
        if ($errors) {
            return self::index($app, $errors, $values, 422);
        }
        $id = $existing ? (int) $existing['id'] : $admins->create($values['name'], $values['email']);
        $admins->setActive($id, true);
        $token = (new Tokens($app->db))->issue('invite', $id, 72 * 3600);
        $app->mail(new Message(Admins::normalize($values['email']), 'You are invited to the oslopack admin',
            "Choose your password with this link. It works once and expires in 72 hours.\n\n" . $app->url('/admin/set-password?token=' . $token), null, 'admin-invite'));
        return Page::done($app, 'Invitation created. Check that the email arrives.', '/admin/users');
    }

    public static function setActive(App $app, Request $req, array $params): Response
    {
        $admins = new Admins($app->db);
        $id = (int) $params['id'];
        if (!$admins->find($id)) {
            return $app->error($req, 404, 'Page not found.');
        }
        $active = $req->input('active') === '1';
        // the person signed in is always active, so refusing "self" also protects the last admin
        if (!$active && $id === (int) (new AdminAuth($app))->user()['id']) {
            return self::index($app, ['form' => 'You cannot disable your own account.'], status: 422);
        }
        $admins->setActive($id, $active);
        if (!$active) {
            $tokens = new Tokens($app->db);
            $tokens->revoke('reset', $id);
            $tokens->revoke('invite', $id);
        }
        return Page::done($app, $active ? 'User enabled.' : 'User disabled.', '/admin/users');
    }
}
