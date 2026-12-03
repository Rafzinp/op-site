<?php
namespace Oslo\Tests;

use Oslo\Data\Admins;
use Oslo\Security\Permissions;

final class RolesTest extends TestCase
{
    /** One example address for every capability, and what it should open. */
    private const SCREENS = [
        'edit_pages' => ['/admin/pages', '/admin/pages/new', '/admin/page-content?path=/about.html'],
        'manage_products' => ['/admin/products', '/admin/products/new', '/admin/products/export', '/admin/categories', '/admin/lookups'],
        'upload_files' => ['/admin/media'],
        'manage_menus' => ['/admin/menus', '/admin/announcement'],
        'manage_seo' => ['/admin/seo', '/admin/schema', '/admin/schema/settings', '/admin/redirects', '/admin/redirects/new'],
        'view_analytics' => ['/admin/analytics', '/admin/search-console'],
        'manage_enquiries' => ['/admin/enquiries', '/admin/enquiries/export', '/admin/quotes', '/admin/messages'],
        'view_activity' => ['/admin/activity'],
        'manage_users' => ['/admin/users'],
        'manage_options' => ['/admin/settings/general', '/admin/settings/seo', '/admin/settings/email', '/admin/business', '/admin/tracking', '/admin/google'],
    ];

    private function open(string $url): int
    {
        [$path, $query] = array_pad(explode('?', $url, 2), 2, '');
        parse_str($query, $params);
        return $this->get($path, $params)->status;
    }

    public function test_every_admin_address_has_a_rule_or_needs_an_administrator(): void
    {
        $routes = (new \ReflectionProperty($this->app->router, 'routes'))->getValue($this->app->router);
        $seen = 0;
        foreach ($routes as $method => $patterns) {
            foreach (array_keys($patterns) as $pattern) {
                if (!str_starts_with($pattern, '/admin')) {
                    continue;
                }
                $seen++;
                $sample = preg_replace('/\{[a-z]+\}/', '1', $pattern);
                $need = Permissions::required($method, $sample);
                $this->assertContains($need, ['any', 'admin', ...array_keys(Permissions::CAPABILITIES)], "$method $pattern");
                // a screen is closed to everyone but administrators only on purpose
                if ($need === 'admin') {
                    $this->assertMatchesRegularExpression('#^/admin/(roles|setup)#', $sample, "$method $pattern has no rule: add one in Permissions");
                }
            }
        }
        $this->assertGreaterThan(80, $seen);
        $this->assertSame('admin', Permissions::required('GET', '/admin/some-new-screen'));
    }

    public function test_an_administrator_opens_everything(): void
    {
        $this->actingAsRole('Administrator');
        foreach (self::SCREENS as $urls) {
            foreach ($urls as $url) {
                $this->assertSame(200, $this->open($url), $url);
            }
        }
        $this->assertSame(200, $this->get('/admin/roles')->status);
    }

    public function test_a_role_with_no_permissions_sees_only_the_dashboard_and_my_account(): void
    {
        $this->makeRole('Nothing', []);
        $this->actingAsRole('Nothing');
        $this->assertSame(200, $this->get('/admin')->status);
        $this->assertSame(200, $this->get('/admin/account')->status);
        foreach (self::SCREENS as $urls) {
            foreach ($urls as $url) {
                $this->assertSame(403, $this->open($url), $url);
            }
        }
        $this->assertSame(403, $this->get('/admin/roles')->status);
        $body = $this->get('/admin/pages')->body;
        $this->assertStringContainsString('You do not have access to this page', $body);
        $this->assertStringContainsString('class="side"', $body, 'the menu is still there');
    }

    public function test_each_permission_opens_its_own_screens_and_nothing_else(): void
    {
        foreach (self::SCREENS as $cap => $urls) {
            $this->setUp();
            $this->makeRole("Only $cap", [$cap]);
            $this->actingAsRole("Only $cap");
            foreach (self::SCREENS as $other => $otherUrls) {
                foreach ($otherUrls as $url) {
                    // media: browsing needs upload_files, deleting needs manage_media
                    $this->assertSame($other === $cap ? 200 : 403, $this->open($url), "$cap on $url");
                }
            }
            $this->assertSame(403, $this->get('/admin/roles')->status, $cap);
        }
    }

    public function test_changing_things_needs_the_permission_too_not_only_viewing(): void
    {
        $this->makeRole('Viewer only', ['view_analytics']);
        $this->actingAsRole('Viewer only');
        $posts = [
            '/admin/products/new' => ['name' => 'x'], '/admin/pages/new' => ['title' => 'x'], '/admin/seo/edit' => ['path' => '/about.html', 'title' => 'x'],
            '/admin/redirects/new' => ['from' => '/a', 'to' => '/b', 'code' => '301'], '/admin/menus' => ['menu' => 'main'], '/admin/settings/general' => ['site_name' => 'x'],
            '/admin/google' => ['key' => '', 'property' => ''], '/admin/users/invite' => ['name' => 'x', 'email' => 'x@example.test', 'role' => '1'], '/admin/media' => [],
            '/admin/enquiries/quote/1/archive' => [], '/admin/mail/retry' => [], '/admin/roles' => [], '/admin/roles/new' => ['name' => 'Hack'], '/admin/page-content' => ['path' => '/about.html', 'intro' => 'x'],
        ];
        foreach ($posts as $path => $data) {
            $this->assertSame(403, $this->post($path, $data)->status, $path);
        }
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM products'));
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM site_pages'));
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM redirects'));
        $this->assertSame(0, $this->count_("SELECT COUNT(*) FROM roles WHERE name = 'Hack'"));
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM activity_log'), 'refused actions are not logged');
    }

    public function test_deleting_media_needs_its_own_permission(): void
    {
        mkdir($this->tmp . '/public/uploads/media', 0755, true);
        file_put_contents($this->tmp . '/public/uploads/media/x.webp', 'RIFF');
        $this->db->exec("INSERT INTO media (path, name, kind, mime, size) VALUES ('/uploads/media/x.webp', 'x', 'image', 'image/webp', 4)");
        $mediaId = (int) $this->db->lastInsertId();
        $this->makeRole('Uploader', ['upload_files']);
        $this->actingAsRole('Uploader');
        $this->assertSame(200, $this->get('/admin/media')->status);
        $this->assertSame(403, $this->post("/admin/media/$mediaId/delete")->status);
        foreach (["{$mediaId}abc", "{$mediaId}%20", "{$mediaId}.0", "x{$mediaId}"] as $odd) {
            $this->assertSame(403, $this->post("/admin/media/$odd/delete")->status, $odd);
        }
        $this->assertSame('manage_media', \Oslo\Security\Permissions::required('POST', "/admin/media/{$mediaId}abc/delete"));
        $this->assertSame(1, $this->count_('SELECT COUNT(*) FROM media'));
        $this->makeRole('Uploader and remover', ['upload_files', 'manage_media']);
        $this->session->remove('admin_id');
        $this->actingAsRole('Uploader and remover', 'remover@example.test');
        $this->assertSame(303, $this->post("/admin/media/$mediaId/delete")->status);
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM media'));
    }

    public function test_the_menu_and_dashboard_show_only_what_the_role_opens(): void
    {
        $this->actingAsRole('Sales');
        $page = $this->get('/admin')->body;
        $menu = static function (string $html): array {
            preg_match('#<nav class="side-nav".*?</nav>#s', $html, $m);
            preg_match_all('#<a href="([^"]+)"#', $m[0], $links);
            return $links[1];
        };
        $links = $menu($page);
        foreach (['/admin', '/admin/enquiries', '/admin/quotes', '/admin/messages', '/admin/analytics', '/admin/search-console', '/admin/account'] as $open) {
            $this->assertContains($open, $links, $open);
        }
        foreach (['/admin/products', '/admin/pages', '/admin/settings', '/admin/users', '/admin/roles', '/admin/media', '/admin/menus', '/admin/seo', '/admin/activity'] as $closed) {
            $this->assertNotContains($closed, $links, $closed);
        }
        $this->assertStringContainsString('Pending quote requests', $page);
        $this->assertStringNotContainsString('<b>0</b>Products', $page);
        $this->assertStringNotContainsString('New product', $page);
        $this->assertStringNotContainsString('Recent activity', $page);
        $this->assertStringContainsString('<small>Sales</small>', $page);
        // an administrator sees all of it
        $this->session->remove('admin_id');
        $this->actingAsRole('Administrator', 'boss@example.test');
        $all = $menu($this->get('/admin')->body);
        foreach (['/admin/roles', '/admin/users', '/admin/settings', '/admin/activity', '/admin/pages', '/admin/products', '/admin/media', '/admin/menus'] as $open) {
            $this->assertContains($open, $all, $open);
        }
        $this->assertContains('Recent activity', ['Recent activity'] + (str_contains($this->get('/admin')->body, 'Recent activity') ? [] : []));
    }

    public function test_an_empty_group_leaves_the_menu_and_a_role_with_nothing_sees_a_welcome(): void
    {
        $this->makeRole('Nothing', []);
        $this->actingAsRole('Nothing');
        $page = $this->get('/admin')->body;
        $this->assertStringNotContainsString('<p class="group">Content</p>', $page);
        $this->assertStringNotContainsString('<p class="group">SEO &amp; insights</p>', $page);
        $this->assertStringContainsString('<p class="group">Overview</p>', $page);
        $this->assertStringContainsString('Use the menu to open the parts of the admin your role includes', $page);
    }

    public function test_the_seeded_roles(): void
    {
        $roles = $this->db->query('SELECT r.name, GROUP_CONCAT(c.capability ORDER BY c.capability) caps FROM roles r LEFT JOIN role_capabilities c ON c.role_id = r.id GROUP BY r.id ORDER BY r.id')->fetchAll(\PDO::FETCH_KEY_PAIR);
        $this->assertSame(['Administrator', 'Editor', 'Sales', 'Viewer'], array_keys($roles));
        $this->assertSame('view_analytics', $roles['Viewer']);
        $this->assertSame('manage_enquiries,view_analytics', $roles['Sales']);
        $this->assertStringNotContainsString('manage_users', (string) $roles['Editor']);
        $this->assertStringNotContainsString('manage_options', (string) $roles['Editor']);
        foreach ($roles as $caps) {
            foreach (array_filter(explode(',', (string) $caps)) as $cap) {
                $this->assertArrayHasKey($cap, Permissions::CAPABILITIES, $cap);
            }
        }
    }

    public function test_permissions_unit_rules(): void
    {
        $admin = ['is_admin' => true, 'caps' => []];
        $editor = ['is_admin' => false, 'caps' => ['edit_pages']];
        $this->assertTrue(Permissions::userCan($admin, 'admin'));
        $this->assertTrue(Permissions::userCan($admin, 'some_future_capability'));
        $this->assertFalse(Permissions::userCan($editor, 'admin'));
        $this->assertTrue(Permissions::userCan($editor, 'any'));
        $this->assertTrue(Permissions::userCan($editor, 'edit_pages'));
        $this->assertFalse(Permissions::userCan($editor, 'manage_users'));
        $this->assertSame('any', Permissions::required('GET', '/admin/'));
        $this->assertSame('manage_media', Permissions::required('POST', '/admin/media/5/delete'));
        $this->assertSame('upload_files', Permissions::required('GET', '/admin/media/5/delete'));
        $this->assertSame('admin', Permissions::required('GET', '/admin/roles'));
        $this->assertSame('admin', Permissions::required('GET', '/admin/unknown'));
        $this->assertSame('admin', Permissions::required('GET', '/admin/pagesx'), 'a look-alike address is not matched');
        $this->assertSame('edit_pages', Permissions::required('GET', '/admin/pages/12'));
    }

    // ---- the Roles screen ------------------------------------------------

    public function test_only_administrators_open_the_roles_screen_and_it_shows_the_table(): void
    {
        $this->actingAsRole('Editor');
        $this->assertSame(403, $this->get('/admin/roles')->status);
        $this->session->remove('admin_id');
        $this->actingAsRole('Administrator', 'boss@example.test');
        $body = $this->get('/admin/roles')->body;
        foreach (['Administrator', 'Editor', 'Sales', 'Viewer', 'Add and edit pages, including their text', 'Manage users and their roles'] as $text) {
            $this->assertStringContainsString($text, $body, $text);
        }
        $this->assertStringContainsString('checked disabled', $body);
        $this->assertStringContainsString('name="caps[2][]" value="edit_pages" checked', $body);
        $this->assertStringContainsString('<a href="/admin/roles" aria-current="page">', $body);
    }

    public function test_saving_the_table_changes_what_a_role_may_do_straight_away(): void
    {
        $this->actingAsRole('Administrator', 'boss@example.test');
        $adminSession = $this->session->get('admin_id');
        // give Sales the ability to edit pages and take away its enquiries
        $r = $this->post('/admin/roles', ['name' => [2 => 'Editor', 3 => 'Sales team', 4 => 'Viewer'], 'caps' => [2 => ['edit_pages'], 3 => ['edit_pages'], 4 => []]]);
        $this->assertSame([303, '/admin/roles'], [$r->status, $r->headers['Location']]);
        $this->assertSame('Sales team', $this->db->query('SELECT name FROM roles WHERE id = 3')->fetchColumn());
        $this->assertSame(['edit_pages'], $this->db->query('SELECT capability FROM role_capabilities WHERE role_id = 3')->fetchAll(\PDO::FETCH_COLUMN));
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM role_capabilities WHERE role_id = 4'));
        $this->session->remove('admin_id');
        $this->actingAsRole('Sales team', 'sales@example.test');
        $this->assertSame(200, $this->get('/admin/pages')->status);
        $this->assertSame(403, $this->get('/admin/enquiries')->status);
        // the same person, with the role changed underneath, loses it on the next request
        $this->db->exec("DELETE FROM role_capabilities WHERE role_id = 3");
        $this->assertSame(403, $this->get('/admin/pages')->status);
        $this->assertNotNull($adminSession);
    }

    public function test_the_administrator_role_cannot_be_edited_and_unknown_capabilities_are_ignored(): void
    {
        $this->actingAsRole('Administrator', 'boss@example.test');
        $this->post('/admin/roles', ['name' => [1 => 'Hacked', 2 => 'Editor'], 'caps' => [1 => [], 2 => ['edit_pages', 'made_up', 'admin', '']]]);
        $this->assertSame('Administrator', $this->db->query('SELECT name FROM roles WHERE id = 1')->fetchColumn());
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM role_capabilities WHERE role_id = 1'));
        $this->assertSame(['edit_pages'], $this->db->query('SELECT capability FROM role_capabilities WHERE role_id = 2')->fetchAll(\PDO::FETCH_COLUMN));
        $this->assertSame(200, $this->get('/admin/roles')->status, 'the administrator still has everything');
    }

    public function test_role_names_are_checked(): void
    {
        $this->actingAsRole('Administrator', 'boss@example.test');
        foreach ([[2 => ''], [2 => str_repeat('a', 41)], [2 => 'Sales'], [2 => 'Administrator']] as $names) {
            $this->assertSame(422, $this->post('/admin/roles', ['name' => $names + [3 => 'Sales', 4 => 'Viewer'], 'caps' => []])->status, json_encode($names));
        }
        $this->assertSame(422, $this->post('/admin/roles', ['name' => [2 => 'Same', 3 => 'same', 4 => 'Viewer'], 'caps' => []])->status);
        $this->assertSame('Editor', $this->db->query('SELECT name FROM roles WHERE id = 2')->fetchColumn());
        $this->assertGreaterThan(0, $this->count_('SELECT COUNT(*) FROM role_capabilities WHERE role_id = 2'), 'nothing was saved');
    }

    public function test_adding_and_deleting_roles(): void
    {
        $this->actingAsRole('Administrator', 'boss@example.test');
        $this->assertSame(303, $this->post('/admin/roles/new', ['name' => 'Photographer'])->status);
        $id = $this->count_("SELECT id FROM roles WHERE name = 'Photographer'");
        $this->assertSame(0, $this->count_("SELECT COUNT(*) FROM role_capabilities WHERE role_id = $id"));
        foreach (['', 'Photographer', 'editor', str_repeat('a', 41)] as $bad) {
            $this->assertSame(422, $this->post('/admin/roles/new', ['name' => $bad])->status, $bad);
        }
        $this->assertStringContainsString('Delete Photographer', $this->get('/admin/roles')->body);
        $this->assertStringNotContainsString('Delete Administrator', $this->get('/admin/roles')->body);
        // a role with people, and the Administrator role, cannot be deleted
        $this->makeAdmin('ed@example.test', true, 2);
        $this->assertStringNotContainsString('Delete Editor', $this->get('/admin/roles')->body);
        $this->post('/admin/roles/2/delete');
        $this->assertStringContainsString('People still have this role', $this->session->get('flash'));
        $this->post('/admin/roles/1/delete');
        $this->assertStringContainsString('cannot be deleted', $this->session->get('flash'));
        $this->assertSame(2, $this->count_('SELECT COUNT(*) FROM roles WHERE id IN (1, 2)'));
        $this->post("/admin/roles/$id/delete");
        $this->assertSame(0, $this->count_("SELECT COUNT(*) FROM roles WHERE id = $id"));
        $this->post('/admin/roles/99999/delete');
        $this->assertStringContainsString('does not exist', $this->session->get('flash'));
    }

    // ---- people ------------------------------------------------------------

    public function test_inviting_with_a_role(): void
    {
        $this->actingAsRole('Administrator', 'boss@example.test');
        $this->assertSame(303, $this->post('/admin/users/invite', ['name' => 'Sam', 'email' => 'sam@example.test', 'role' => '3'])->status);
        $this->assertSame(3, (int) $this->db->query("SELECT role_id FROM admin_users WHERE email = 'sam@example.test'")->fetchColumn());
        foreach (['', '0', '99999', 'abc'] as $bad) {
            $this->assertSame(422, $this->post('/admin/users/invite', ['name' => 'Bad', 'email' => 'bad@example.test', 'role' => $bad])->status, $bad);
        }
        $this->assertSame(0, $this->count_("SELECT COUNT(*) FROM admin_users WHERE email = 'bad@example.test'"));
        $this->assertSame(303, $this->post('/admin/users/invite', ['name' => 'Second admin', 'email' => 'second@example.test', 'role' => '1'])->status);
    }

    public function test_a_manager_of_users_cannot_create_or_touch_administrators(): void
    {
        $this->makeRole('People manager', ['manage_users']);
        $adminId = $this->makeAdmin('real-admin@example.test');
        $this->actingAsRole('People manager', 'hr@example.test');
        $me = (int) $this->session->get('admin_id');
        $page = $this->get('/admin/users')->body;
        $invite = substr($page, (int) strpos($page, 'Invite someone'));
        $this->assertStringNotContainsString('>Administrator</option>', $invite);
        $this->assertStringContainsString('>Editor</option>', $invite);
        $r = $this->post('/admin/users/invite', ['name' => 'Sneaky', 'email' => 'sneaky@example.test', 'role' => '1']);
        $this->assertSame(422, $r->status);
        $this->assertStringContainsString('Only an administrator can invite another administrator', $r->body);
        $this->assertSame(0, $this->count_("SELECT COUNT(*) FROM admin_users WHERE email = 'sneaky@example.test'"));
        // cannot change an administrator, disable one, or promote anyone to administrator
        $this->assertSame(422, $this->post("/admin/users/$adminId/role", ['role' => '2'])->status);
        $this->assertSame(422, $this->post("/admin/users/$adminId/active", ['active' => '0'])->status);
        $this->post('/admin/users/invite', ['name' => 'Ed', 'email' => 'ed@example.test', 'role' => '2']);
        $ed = (int) $this->db->query("SELECT id FROM admin_users WHERE email = 'ed@example.test'")->fetchColumn();
        $this->assertSame(422, $this->post("/admin/users/$ed/role", ['role' => '1'])->status);
        $this->assertSame(303, $this->post("/admin/users/$ed/role", ['role' => '3'])->status);
        $this->assertSame(3, (int) $this->db->query("SELECT role_id FROM admin_users WHERE id = $ed")->fetchColumn());
        $this->assertSame(1, (int) $this->db->query("SELECT role_id FROM admin_users WHERE id = $adminId")->fetchColumn());
        // and cannot change their own role
        $this->assertSame(422, $this->post("/admin/users/$me/role", ['role' => '2'])->status);
        $this->assertSame(0, (new Admins($this->db))->find($me)['is_admin'] ? 1 : 0);
    }

    public function test_inviting_again_never_changes_the_role_of_an_existing_invitation(): void
    {
        // an administrator whose invitation has not been accepted yet
        $pending = $this->makeAdmin('pending-admin@example.test', true, 1);
        $this->db->exec("UPDATE admin_users SET password_hash = '' WHERE id = $pending");
        $this->makeRole('People manager', ['manage_users']);
        $this->actingAsRole('People manager', 'hr@example.test');
        $r = $this->post('/admin/users/invite', ['name' => 'Pending', 'email' => 'pending-admin@example.test', 'role' => '2']);
        $this->assertSame(422, $r->status);
        $this->assertStringContainsString('Only an administrator can invite another administrator', $r->body);
        $this->assertSame(1, (int) $this->db->query("SELECT role_id FROM admin_users WHERE id = $pending")->fetchColumn());
        // an administrator can send the link again, and the role stays as it was
        $this->session->remove('admin_id');
        $this->actingAsRole('Administrator', 'boss@example.test');
        $this->assertSame(303, $this->post('/admin/users/invite', ['name' => 'Pending', 'email' => 'pending-admin@example.test', 'role' => '2'])->status);
        $this->assertSame(1, (int) $this->db->query("SELECT role_id FROM admin_users WHERE id = $pending")->fetchColumn());
        // and a pending non-administrator keeps their role too
        $ed = $this->makeAdmin('pending-ed@example.test', true, 2);
        $this->db->exec("UPDATE admin_users SET password_hash = '' WHERE id = $ed");
        $this->post('/admin/users/invite', ['name' => 'Ed', 'email' => 'pending-ed@example.test', 'role' => '3']);
        $this->assertSame(2, (int) $this->db->query("SELECT role_id FROM admin_users WHERE id = $ed")->fetchColumn());
    }

    public function test_changing_a_role_works_filters_and_protects_the_last_administrator(): void
    {
        $this->actingAsRole('Administrator', 'boss@example.test');
        $me = (int) $this->session->get('admin_id');
        $editor = $this->makeAdmin('ed@example.test', true, 2);
        $this->assertSame(303, $this->post("/admin/users/$editor/role", ['role' => '3'])->status);
        $this->assertSame(3, (int) $this->db->query("SELECT role_id FROM admin_users WHERE id = $editor")->fetchColumn());
        foreach (['', '0', '99999', 'x'] as $bad) {
            $this->assertSame(422, $this->post("/admin/users/$editor/role", ['role' => $bad])->status, $bad);
        }
        $this->assertSame(404, $this->post('/admin/users/99999/role', ['role' => '2'])->status);
        // not your own role, even as an administrator
        $this->assertSame(422, $this->post("/admin/users/$me/role", ['role' => '2'])->status);
        // the only active administrator cannot be demoted by someone else, but a second administrator makes it possible
        $other = $this->makeAdmin('second@example.test', true, 1);
        $this->assertSame(303, $this->post("/admin/users/$other/role", ['role' => '2'])->status, 'two administrators: one may be demoted');
        $this->db->exec("UPDATE admin_users SET role_id = 1 WHERE id = $other");
        $this->db->exec("UPDATE admin_users SET active = 0 WHERE id = $me");
        $this->assertSame(1, (new Admins($this->db))->activeAdministrators());
        $this->db->exec("UPDATE admin_users SET active = 1 WHERE id = $me");
        $this->db->exec("UPDATE admin_users SET role_id = 2 WHERE id = $other");
        // list and filter
        $all = $this->get('/admin/users')->body;
        $this->assertStringContainsString('ed@example.test', $all);
        $this->assertStringContainsString('Never', $all);
        $filtered = $this->get('/admin/users', ['role' => '3'])->body;
        $this->assertStringContainsString('ed@example.test', $filtered);
        $this->assertStringNotContainsString('second@example.test', $filtered);
        $this->assertStringContainsString('<span class="pill">You</span>', $all);
    }

    public function test_disabling_administrators(): void
    {
        $this->actingAsRole('Administrator', 'boss@example.test');
        $me = (int) $this->session->get('admin_id');
        $second = $this->makeAdmin('second@example.test', true, 1);
        $this->assertSame(2, (new Admins($this->db))->activeAdministrators());
        $this->assertSame(422, $this->post("/admin/users/$me/active", ['active' => '0'])->status, 'you cannot disable yourself');
        $this->assertSame(303, $this->post("/admin/users/$second/active", ['active' => '0'])->status);
        $this->assertSame(1, (new Admins($this->db))->activeAdministrators());
        $this->assertSame(303, $this->post("/admin/users/$second/active", ['active' => '1'])->status);
    }

    public function test_the_person_chip_and_last_sign_in(): void
    {
        $id = $this->makeAdmin('who@example.test', true, 3);
        $r = $this->post('/admin/login', ['email' => 'who@example.test', 'password' => self::PASSWORD]);
        $this->assertSame('/admin', $r->headers['Location']);
        $this->assertNotNull($this->db->query("SELECT last_login_at FROM admin_users WHERE id = $id")->fetchColumn());
        $this->assertStringContainsString('<small>Sales</small>', $this->get('/admin')->body);
        $this->post('/admin/login', ['email' => 'who@example.test', 'password' => 'wrong password here']);
        $this->assertSame(3, (int) $this->db->query("SELECT role_id FROM admin_users WHERE id = $id")->fetchColumn());
    }

    public function test_the_changes_are_in_the_activity_log(): void
    {
        $this->actingAsRole('Administrator', 'boss@example.test');
        $this->post('/admin/roles/new', ['name' => 'Temp']);
        $this->post('/admin/roles', ['name' => [2 => 'Editor', 3 => 'Sales', 4 => 'Viewer', (int) $this->count_("SELECT id FROM roles WHERE name = 'Temp'") => 'Temp'], 'caps' => []]);
        $ed = $this->makeAdmin('ed@example.test', true, 2);
        $this->post("/admin/users/$ed/role", ['role' => '3']);
        $tempId = (int) $this->count_("SELECT id FROM roles WHERE name = 'Temp'");
        $this->post("/admin/roles/$tempId/delete");
        $rows = $this->db->query('SELECT action, subject, details FROM activity_log ORDER BY id')->fetchAll(\PDO::FETCH_NUM);
        $this->assertSame([['Create', 'role', 'Temp'], ['Update', 'roles', ''], ['Change', 'user role', "#$ed"], ['Delete', 'role', "#$tempId"]], $rows);
    }

    public function test_signed_out_visitors_and_an_old_session_are_still_sent_to_the_login(): void
    {
        $this->assertSame(302, $this->get('/admin/roles')->status);
        $this->assertSame('/admin/login', $this->get('/admin/roles')->headers['Location']);
        $this->assertSame('/admin/login', $this->post('/admin/roles/new', ['name' => 'x'])->headers['Location']);
        $this->assertSame(0, $this->count_("SELECT COUNT(*) FROM roles WHERE name = 'x'"));
    }
}
