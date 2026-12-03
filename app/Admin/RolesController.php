<?php
namespace Oslo\Admin;

use Oslo\Data\Roles;
use Oslo\Http\App;
use Oslo\Http\Request;
use Oslo\Http\Response;
use Oslo\Security\Permissions;

/** What each role may do. Only administrators can open this screen. */
final class RolesController
{
    public static function routes(App $app): void
    {
        $r = $app->router;
        $r->get('/admin/roles', fn (App $a) => self::show($a));
        $r->post('/admin/roles', self::save(...));
        $r->post('/admin/roles/new', self::create(...));
        $r->post('/admin/roles/{id}/delete', function (App $a, Request $q, array $p) {
            $problem = (new Roles($a->db))->delete((int) $p['id']);
            return Page::done($a, $problem ?? 'Role deleted.', '/admin/roles');
        });
    }

    private static function show(App $app, array $errors = [], int $status = 200): Response
    {
        return Page::render($app, 'roles', ['roles' => (new Roles($app->db))->all(), 'capabilities' => Permissions::CAPABILITIES, 'errors' => $errors], 'Roles & permissions', $status);
    }

    private static function save(App $app, Request $req): Response
    {
        $roles = new Roles($app->db);
        $names = (array) ($req->post['name'] ?? []);
        $caps = (array) ($req->post['caps'] ?? []);
        $errors = [];
        $changes = [];
        foreach ($roles->all() as $role) {
            if ($role['is_admin']) {
                continue;
            }
            $name = is_string($names[$role['id']] ?? null) ? trim($names[$role['id']]) : $role['name'];
            if ($problem = $roles->nameProblem($name, $role['id'])) {
                $errors[$role['id']] = $problem;
            }
            $changes[$role['id']] = [$name, array_values(array_filter((array) ($caps[$role['id']] ?? []), 'is_string'))];
        }
        // two roles cannot end up with the same name
        $seen = [];
        foreach ($changes as $id => [$name]) {
            if (isset($seen[mb_strtolower($name)])) {
                $errors[$id] = 'Another role already has this name.';
            }
            $seen[mb_strtolower($name)] = true;
        }
        if ($errors) {
            return self::show($app, $errors, 422);
        }
        foreach ($changes as $id => [$name, $list]) {
            $roles->save($id, $name, $list);
        }
        return Page::done($app, 'Saved. The new permissions apply straight away.', '/admin/roles');
    }

    private static function create(App $app, Request $req): Response
    {
        $roles = new Roles($app->db);
        $name = $req->input('name');
        if ($problem = $roles->nameProblem($name, null)) {
            return self::show($app, ['new' => $problem], 422);
        }
        $roles->create($name);
        return Page::done($app, 'Role added. Tick what it may do, then save.', '/admin/roles');
    }
}
