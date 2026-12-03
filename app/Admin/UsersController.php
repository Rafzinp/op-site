<?php
namespace Oslo\Admin;

use Oslo\Data\Admins;
use Oslo\Data\Roles;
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
        $app->router->get('/admin/users', fn (App $a, Request $q) => self::index($a, [], ['name' => '', 'email' => '', 'role' => ''], 200, (int) $q->param('role')));
        $app->router->post('/admin/users/invite', self::invite(...));
        $app->router->post('/admin/users/{id}/active', self::setActive(...));
        $app->router->post('/admin/users/{id}/role', self::setRole(...));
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

    private static function index(App $app, array $errors = [], array $values = ['name' => '', 'email' => '', 'role' => ''], int $status = 200, int $filter = 0): Response
    {
        return Page::render($app, 'users', [
            'users' => (new Admins($app->db))->all($filter), 'me' => (new AdminAuth($app))->user(), 'errors' => $errors, 'values' => $values + ['role' => ''],
            'roles' => (new Roles($app->db))->all(), 'filter' => $filter,
        ], 'Users', $status);
    }

    /** Only an administrator may hand out or change the Administrator role, or change an administrator. */
    private static function mayAssign(?array $actor, ?array $role): bool
    {
        return $actor !== null && $role !== null && (!$role['is_admin'] || !empty($actor['is_admin']));
    }

    public static function invite(App $app, Request $req): Response
    {
        $values = ['name' => $req->input('name'), 'email' => $req->input('email'), 'role' => $req->input('role')];
        $admins = new Admins($app->db);
        $errors = self::validate($values);
        $role = (new Roles($app->db))->find((int) $values['role']);
        if ($role === null) {
            $errors['role'] = 'Choose a role.';
        } elseif (!self::mayAssign((new AdminAuth($app))->user(), $role)) {
            $errors['role'] = 'Only an administrator can invite another administrator.';
        }
        $existing = $errors ? null : $admins->byEmail($values['email']);
        if ($existing && $existing['password_hash'] !== '') {
            $errors['email'] = 'That person already has an account.';
        } elseif ($existing && !empty($admins->find((int) $existing['id'])['is_admin']) && empty((new AdminAuth($app))->user()['is_admin'])) {
            $errors['email'] = 'Only an administrator can invite another administrator.';
        }
        if ($errors) {
            return self::index($app, $errors, $values, 422);
        }
        // inviting again only sends a new link: the role of an existing account is changed on the Users list, with its safety rules
        $id = $existing ? (int) $existing['id'] : $admins->create($values['name'], $values['email'], '', (int) $role['id']);
        $admins->setActive($id, true);
        $token = (new Tokens($app->db))->issue('invite', $id, 72 * 3600);
        $app->mail(new Message(Admins::normalize($values['email']), 'You are invited to the oslopack admin',
            "Choose your password with this link. It works once and expires in 72 hours.\n\n" . $app->url('/admin/set-password?token=' . $token), null, 'admin-invite'));
        return Page::done($app, 'Invitation created. Check that the email arrives.', '/admin/users');
    }

    public static function setRole(App $app, Request $req, array $params): Response
    {
        $admins = new Admins($app->db);
        $roles = new Roles($app->db);
        $id = (int) $params['id'];
        $target = $admins->find($id);
        if (!$target) {
            return $app->error($req, 404, 'Page not found.');
        }
        $actor = (new AdminAuth($app))->user();
        $role = $roles->find((int) $req->input('role'));
        if ($role === null) {
            return self::index($app, ['form' => 'Choose a role.'], status: 422);
        }
        if ($id === (int) $actor['id']) {
            return self::index($app, ['form' => 'You cannot change your own role. Ask another administrator.'], status: 422);
        }
        if (!self::mayAssign($actor, $role) || ($target['is_admin'] && empty($actor['is_admin']))) {
            return self::index($app, ['form' => 'Only an administrator can change an administrator or give the Administrator role.'], status: 422);
        }
        if ($target['is_admin'] && !$role['is_admin'] && $target['active'] && $admins->activeAdministrators() <= 1) {
            return self::index($app, ['form' => 'There must always be one active administrator.'], status: 422);
        }
        $admins->setRole($id, (int) $role['id']);
        return Page::done($app, 'Role changed. It applies straight away.', '/admin/users');
    }

    public static function setActive(App $app, Request $req, array $params): Response
    {
        $admins = new Admins($app->db);
        $id = (int) $params['id'];
        if (!$admins->find($id)) {
            return $app->error($req, 404, 'Page not found.');
        }
        $actor = (new AdminAuth($app))->user();
        $target = $admins->find($id);
        if ($target['is_admin'] && empty($actor['is_admin'])) {
            return self::index($app, ['form' => 'Only an administrator can change an administrator.'], status: 422);
        }
        $active = $req->input('active') === '1';
        if (!$active && $target['is_admin'] && $target['active'] && $admins->activeAdministrators() <= 1) {
            return self::index($app, ['form' => 'There must always be one active administrator.'], status: 422);
        }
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
