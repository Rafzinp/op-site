<?php
namespace Oslo\Tests;

final class ActivityTest extends TestCase
{
    private function last(): array
    {
        return $this->db->query('SELECT * FROM activity_log ORDER BY id DESC LIMIT 1')->fetch() ?: [];
    }

    public function test_sign_in_and_sign_out_are_recorded_with_the_name(): void
    {
        $this->makeAdmin();
        $this->post('/admin/login', ['email' => 'admin@example.test', 'password' => self::PASSWORD]);
        $row = $this->last();
        $this->assertSame(['Admin', 'Sign in', 'user', 'Signed in'], [$row['admin_name'], $row['action'], $row['subject'], $row['details']]);
        $this->post('/admin/logout');
        $this->assertSame(['Sign out', 'user'], [$this->last()['action'], $this->last()['subject']]);
        $this->assertSame(2, $this->count_('SELECT COUNT(*) FROM activity_log'));
    }

    public function test_failed_sign_ins_are_not_recorded(): void
    {
        $this->makeAdmin();
        $this->post('/admin/login', ['email' => 'admin@example.test', 'password' => 'wrong password here']);
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM activity_log'));
    }

    public function test_changes_are_recorded_after_they_succeed(): void
    {
        $this->actingAsAdmin();
        $this->post('/admin/seo/edit', ['path' => '/about.html', 'title' => 'About Oslopack']);
        $this->assertSame(['Update', 'page SEO', '/about.html'], [$this->last()['action'], $this->last()['subject'], $this->last()['details']]);

        $this->post('/admin/redirects/new', ['from' => '/old', 'to' => '/new', 'code' => '301']);
        $this->assertSame(['Create', 'redirect', '/old → /new'], [$this->last()['action'], $this->last()['subject'], $this->last()['details']]);

        $this->post('/admin/business', [
            'contact_phone_1' => '+974 1', 'contact_phone_2' => '', 'contact_mobile_1' => '', 'contact_mobile_2' => '+974 2', 'contact_whatsapp' => '97470188064',
            'contact_email' => 'sales@example.test', 'contact_address' => 'Doha', 'contact_po_box' => '', 'notify_email' => 'sales@example.test',
        ]);
        $this->assertSame(['Update', 'settings', 'business'], [$this->last()['action'], $this->last()['subject'], $this->last()['details']]);
    }

    public function test_refused_and_unauthenticated_actions_leave_no_entry(): void
    {
        $this->post('/admin/redirects/new', ['from' => '/old', 'to' => '/new', 'code' => '301']);
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM activity_log'));
        $this->actingAsAdmin();
        $this->post('/admin/redirects/new', ['from' => 'bad', 'to' => '/new', 'code' => '301']);
        $this->post('/admin/seo/edit', ['path' => '/nope', 'title' => 'x']);
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM activity_log'));
    }

    public function test_a_session_that_ended_is_not_logged_as_an_action(): void
    {
        $this->actingAsAdmin();
        $this->db->exec('UPDATE admin_users SET session_version = session_version + 1');
        $this->post('/admin/seo/edit', ['path' => '/about.html', 'title' => 'x']);
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM activity_log'));
    }

    public function test_the_log_page_lists_newest_first_in_pages(): void
    {
        $this->actingAsAdmin();
        for ($i = 1; $i <= 35; $i++) {
            $this->db->prepare("INSERT INTO activity_log (admin_name, action, subject, details, created_at) VALUES ('Admin', 'Update', 'product', ?, ?)")
                ->execute(["item $i", sprintf('2026-01-01 10:%02d:00', $i)]);
        }
        $first = $this->get('/admin/activity');
        $this->assertSame(200, $first->status);
        $this->assertStringContainsString('item 35', $first->body);
        $this->assertStringNotContainsString('item 5<', $first->body);
        $this->assertStringContainsString('1–30 of 35', $first->body);
        $second = $this->get('/admin/activity', ['page' => '2']);
        $this->assertStringContainsString('item 5<', $second->body);
        $this->assertStringContainsString('31–35 of 35', $second->body);
        $this->assertSame(200, $this->get('/admin/activity', ['page' => '99'])->status);
    }

    public function test_the_log_page_needs_a_signed_in_admin_and_escapes_details(): void
    {
        $this->assertSame(302, $this->get('/admin/activity')->status);
        $this->actingAsAdmin();
        $this->db->exec("INSERT INTO activity_log (admin_name, action, subject, details) VALUES ('<b>x</b>', 'Update', 'product', '<script>alert(1)</script>')");
        $body = $this->get('/admin/activity')->body;
        $this->assertStringNotContainsString('<script>alert(1)', $body);
        $this->assertStringContainsString('&lt;script&gt;', $body);
    }
}
