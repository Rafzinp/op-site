<?php
namespace Oslo\Tests;

use Oslo\Mail\Outbox;

final class AdminAuthTest extends TestCase
{
    private function login(string $email, string $password)
    {
        return $this->post('/admin/login', ['email' => $email, 'password' => $password]);
    }

    private function lastMailToken(): string
    {
        $body = $this->db->query('SELECT body FROM email_outbox ORDER BY id DESC LIMIT 1')->fetchColumn();
        $this->assertMatchesRegularExpression('/token=([a-f0-9]{64})/', (string) $body);
        preg_match('/token=([a-f0-9]{64})/', $body, $m);
        return $m[1];
    }

    public function test_signed_out_admin_redirects_to_login(): void
    {
        foreach (['/admin', '/admin/users'] as $path) {
            $r = $this->get($path);
            $this->assertSame(302, $r->status, $path);
            $this->assertSame('/admin/login', $r->headers['Location']);
        }
    }

    public function test_correct_password_signs_in_and_changes_session_id(): void
    {
        $this->makeAdmin();
        $before = $this->session->id();
        $r = $this->login('ADMIN@example.test ', self::PASSWORD);
        $this->assertSame('/admin', $r->headers['Location']);
        $this->assertNotSame($before, $this->session->id());
        $this->assertSame(200, $this->get('/admin/users')->status);
    }

    public function test_wrong_password_and_unknown_email_look_the_same(): void
    {
        $this->makeAdmin();
        $a = $this->login('admin@example.test', 'nope-nope-nope');
        $b = $this->login('admin@example.test', 'nope-nope-nope');
        $c = $this->login('ghost@example.test', 'nope-nope-nope');
        $this->assertSame(422, $a->status);
        $this->assertSame(str_replace('admin@example.test', 'X', $b->body), str_replace('ghost@example.test', 'X', $c->body));
    }

    public function test_sixth_attempt_is_refused_even_with_the_right_password(): void
    {
        $this->makeAdmin();
        for ($i = 0; $i < 5; $i++) {
            $this->login('admin@example.test', 'wrong-password-here');
        }
        $this->assertSame(422, $this->login('admin@example.test', self::PASSWORD)->status);
        $this->assertSame(302, $this->get('/admin')->status);
    }

    public function test_disabled_admin_is_signed_out_on_the_next_request(): void
    {
        $me = $this->actingAsAdmin();
        $this->db->exec('UPDATE admin_users SET active = 0 WHERE id = ' . $me['id']);
        $this->assertSame('/admin/login', $this->get('/admin/users')->headers['Location']);
        $this->assertSame(422, $this->login('admin@example.test', self::PASSWORD)->status);
    }

    public function test_forgot_password_does_not_reveal_unknown_addresses(): void
    {
        $this->makeAdmin();
        $unknown = $this->post('/admin/forgot', ['email' => 'ghost@example.test']);
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM email_outbox'));
        $known = $this->post('/admin/forgot', ['email' => 'admin@example.test']);
        $this->assertSame($unknown->body, $known->body);
        $this->assertSame(1, $this->count_('SELECT COUNT(*) FROM email_outbox'));
    }

    public function test_link_requests_are_limited_to_three_an_hour(): void
    {
        $this->makeAdmin();
        for ($i = 0; $i < 5; $i++) {
            $this->post('/admin/forgot', ['email' => 'admin@example.test']);
        }
        $this->assertSame(3, $this->count_('SELECT COUNT(*) FROM email_outbox'));
    }

    public function test_reset_link_works_once_and_needs_12_characters(): void
    {
        $this->makeAdmin();
        $this->post('/admin/forgot', ['email' => 'admin@example.test']);
        $token = $this->lastMailToken();
        $this->assertSame(200, $this->get('/admin/set-password', ['token' => $token])->status);
        $short = $this->post('/admin/set-password', ['token' => $token, 'password' => 'short']);
        $this->assertSame(422, $short->status);
        $ok = $this->post('/admin/set-password', ['token' => $token, 'password' => 'a-brand-new-password']);
        $this->assertSame(303, $ok->status);
        $this->assertSame(410, $this->post('/admin/set-password', ['token' => $token, 'password' => 'another-new-password'])->status);
        $this->assertSame('/admin', $this->login('admin@example.test', 'a-brand-new-password')->headers['Location']);
    }

    public function test_invite_creates_a_user_who_can_set_a_password(): void
    {
        $this->actingAsAdmin();
        $this->assertSame(303, $this->post('/admin/users/invite', ['name' => 'Sam', 'email' => 'sam@example.test', 'role' => '2'])->status);
        $token = $this->lastMailToken();
        $this->post('/admin/set-password', ['token' => $token, 'password' => 'sams-long-password']);
        $this->post('/admin/logout');
        $this->assertSame('/admin', $this->login('sam@example.test', 'sams-long-password')->headers['Location']);
    }

    public function test_cannot_disable_self_or_the_last_active_admin(): void
    {
        $me = $this->actingAsAdmin();
        $r = $this->post('/admin/users/' . $me['id'] . '/active', ['active' => '0']);
        $this->assertSame(422, $r->status);
        $this->assertSame(1, $this->count_('SELECT COUNT(*) FROM admin_users WHERE active = 1'));
    }

    public function test_disabling_revokes_unused_links(): void
    {
        $this->actingAsAdmin();
        $this->post('/admin/users/invite', ['name' => 'Sam', 'email' => 'sam@example.test', 'role' => '2']);
        $token = $this->lastMailToken();
        $id = $this->count_("SELECT id FROM admin_users WHERE email = 'sam@example.test'");
        $this->post("/admin/users/$id/active", ['active' => '0']);
        $this->assertSame(410, $this->post('/admin/set-password', ['token' => $token, 'password' => 'sams-long-password'])->status);
    }

    public function test_setup_needs_the_token_and_closes_after_the_first_admin(): void
    {
        $this->assertSame(404, $this->get('/admin/setup', ['key' => 'wrong'])->status);
        $this->assertSame(200, $this->get('/admin/setup', ['key' => 'setup-token-for-tests'])->status);
        $r = $this->post('/admin/setup', ['key' => 'setup-token-for-tests', 'name' => 'Owner', 'email' => 'o@example.test', 'password' => 'owner-long-password']);
        $this->assertSame(303, $r->status);
        $this->assertSame(404, $this->get('/admin/setup', ['key' => 'setup-token-for-tests'])->status);
        $this->assertSame(404, $this->post('/admin/setup', ['key' => 'setup-token-for-tests', 'name' => 'X', 'email' => 'x@example.test', 'password' => 'owner-long-password'])->status);
    }
}
