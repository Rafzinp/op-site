<?php
namespace Oslo\Tests;

final class EnquiriesTest extends TestCase
{
    private function quote(string $ref, string $name, string $status = 'Pending', string $at = '2026-12-01 10:00:00'): int
    {
        $this->db->prepare("INSERT INTO quote_requests (reference, submission_key, source, name, email, phone, note, status, estimate_qar, created_at) VALUES (?, ?, 'web', ?, ?, '5551234', '', ?, 120.5, ?)")
            ->execute([$ref, 'k-' . $ref, $name, strtolower($name) . '@example.test', $status, $at]);
        return (int) $this->db->lastInsertId();
    }

    private function message(string $name, array $over = [], string $at = '2026-12-01 11:00:00'): int
    {
        $this->db->prepare('INSERT INTO contact_messages (submission_key, name, email, topic, message, read_at, replied_at, archived_at, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([bin2hex(random_bytes(8)), $name, strtolower($name) . '@example.test', 'Pricing', 'Hello', $over['read'] ?? null, $over['replied'] ?? null, $over['archived'] ?? null, $at]);
        return (int) $this->db->lastInsertId();
    }

    private function seed(): array
    {
        return [
            'q_new' => $this->quote('OP-1', 'Alice', 'Pending', '2026-12-01 09:00:00'),
            'q_done' => $this->quote('OP-2', 'Bob', 'Quoted', '2026-12-01 10:00:00'),
            'm_new' => $this->message('Carol', [], '2026-12-01 11:00:00'),
            'm_read' => $this->message('Dave', ['read' => '2026-12-01 12:00:00'], '2026-12-01 12:00:00'),
            'm_replied' => $this->message('Erin', ['read' => '2026-12-01 12:30:00', 'replied' => '2026-12-01 13:00:00'], '2026-12-01 12:30:00'),
            'm_arch' => $this->message('Frank', ['archived' => '2026-12-02 08:00:00'], '2026-12-01 08:00:00'),
        ];
    }

    public function test_one_list_shows_quotes_and_messages_newest_first_with_counts(): void
    {
        $this->actingAsAdmin();
        $this->seed();
        $body = $this->get('/admin/enquiries')->body;
        foreach (['All (6)', 'New (2)', 'Read (1)', 'Replied (2)', 'Archived (1)'] as $tab) {
            $this->assertStringContainsString($tab, $body, $tab);
        }
        foreach (['OP-1', 'OP-2', 'Carol', 'Dave', 'Erin', 'Frank'] as $who) {
            $this->assertStringContainsString($who, $body, $who);
        }
        $this->assertLessThan(strpos($body, 'OP-1'), strpos($body, 'Erin'));
        $this->assertStringContainsString('Quote request', $body);
        $this->assertStringContainsString('Contact message', $body);
        $this->assertStringContainsString('Estimate QAR 120.50', $body);
        $this->assertStringContainsString('/admin/quotes/', $body);
        $this->assertStringContainsString('/admin/messages/', $body);
    }

    public function test_state_type_and_search_filters(): void
    {
        $this->actingAsAdmin();
        $this->seed();
        $new = $this->get('/admin/enquiries', ['state' => 'new'])->body;
        $this->assertStringContainsString('OP-1', $new);
        $this->assertStringContainsString('Carol', $new);
        $this->assertStringNotContainsString('Dave', $new);
        $this->assertStringNotContainsString('OP-2', $new);
        $replied = $this->get('/admin/enquiries', ['state' => 'replied'])->body;
        $this->assertStringContainsString('OP-2', $replied);
        $this->assertStringContainsString('Erin', $replied);
        $this->assertStringContainsString('Frank', $this->get('/admin/enquiries', ['state' => 'archived'])->body);
        $quotes = $this->get('/admin/enquiries', ['kind' => 'quote'])->body;
        $this->assertStringContainsString('OP-1', $quotes);
        $this->assertStringNotContainsString('Carol', $quotes);
        $this->assertStringContainsString('All (2)', $quotes);
        $found = $this->get('/admin/enquiries', ['q' => 'dave@'])->body;
        $this->assertStringContainsString('Dave', $found);
        $this->assertStringNotContainsString('Carol', $found);
        $this->assertStringContainsString('OP-2', $this->get('/admin/enquiries', ['q' => 'OP-2'])->body);
        $this->assertSame(200, $this->get('/admin/enquiries', ['state' => 'nonsense', 'kind' => 'x', 'page' => '99', 'q' => '%_'])->status);
    }

    public function test_archive_unarchive_and_mark_replied(): void
    {
        $this->actingAsAdmin();
        $ids = $this->seed();
        $r = $this->post("/admin/enquiries/quote/{$ids['q_new']}/archive", ['back' => '/admin/enquiries?state=new']);
        $this->assertSame([303, '/admin/enquiries?state=new'], [$r->status, $r->headers['Location']]);
        $this->assertStringContainsString('Archived (2)', $this->get('/admin/enquiries')->body);
        $this->post("/admin/enquiries/quote/{$ids['q_new']}/unarchive");
        $this->assertStringContainsString('Archived (1)', $this->get('/admin/enquiries')->body);
        $this->post("/admin/enquiries/message/{$ids['m_new']}/replied");
        $replied = $this->db->query("SELECT read_at IS NOT NULL, replied_at IS NOT NULL FROM contact_messages WHERE id = {$ids['m_new']}")->fetch(\PDO::FETCH_NUM);
        $this->assertSame(['1', '1'], array_map('strval', $replied));
        $this->assertStringContainsString('Replied (3)', $this->get('/admin/enquiries')->body);
        // the back address cannot send the admin somewhere else
        $r = $this->post("/admin/enquiries/message/{$ids['m_read']}/archive", ['back' => 'https://evil.test/']);
        $this->assertSame('/admin/enquiries', $r->headers['Location']);
        // unknown things are refused
        $this->assertSame(404, $this->post('/admin/enquiries/message/99999/archive')->status);
        $this->assertSame(404, $this->post("/admin/enquiries/quote/{$ids['q_new']}/replied")->status);
        $this->assertSame(404, $this->post("/admin/enquiries/other/{$ids['q_new']}/archive")->status);
        $this->assertSame(404, $this->post("/admin/enquiries/message/{$ids['m_new']}/delete")->status);
    }

    public function test_the_csv_follows_the_filters_and_is_safe_for_spreadsheets(): void
    {
        $this->actingAsAdmin();
        $this->seed();
        $this->message('=HYPERLINK("x")', [], '2026-12-01 14:00:00');
        $r = $this->get('/admin/enquiries/export', ['kind' => 'message']);
        $this->assertSame(200, $r->status);
        $this->assertStringStartsWith('text/csv', $r->headers['Content-Type']);
        $this->assertStringContainsString('attachment; filename="enquiries-', $r->headers['Content-Disposition']);
        $this->assertStringStartsWith("\xEF\xBB\xBF\"Type\",\"Reference\"", $r->body);
        $this->assertStringContainsString('"Contact message"', $r->body);
        $this->assertStringNotContainsString('OP-1', $r->body);
        $this->assertStringContainsString("\"'=HYPERLINK(\"\"x\"\")\"", $r->body);
        $all = $this->get('/admin/enquiries/export')->body;
        $this->assertStringContainsString('OP-1', $all);
        $this->assertStringContainsString('https://example.test/admin/quotes/', $all);
        $archivedOnly = $this->get('/admin/enquiries/export', ['state' => 'archived'])->body;
        $this->assertStringContainsString('Frank', $archivedOnly);
        $this->assertStringNotContainsString('Carol', $archivedOnly);
    }

    public function test_the_list_is_paged(): void
    {
        $this->actingAsAdmin();
        for ($i = 1; $i <= 25; $i++) {
            $this->message(sprintf('Person%02d', $i), [], sprintf('2026-11-%02d 10:00:00', $i));
        }
        $first = $this->get('/admin/enquiries')->body;
        $this->assertStringContainsString('1–20 of 25', $first);
        $this->assertStringContainsString('Person25', $first);
        $this->assertStringNotContainsString('Person01<', $first);
        $this->assertStringContainsString('Person01', $this->get('/admin/enquiries', ['page' => '2'])->body);
    }

    public function test_it_is_all_behind_the_admin_login_and_in_the_activity_log(): void
    {
        $ids = $this->seed();
        $this->assertSame(302, $this->get('/admin/enquiries')->status);
        $this->assertSame(302, $this->get('/admin/enquiries/export')->status);
        $this->assertSame(302, $this->post("/admin/enquiries/quote/{$ids['q_new']}/archive")->status);
        $this->assertSame(0, $this->count_("SELECT COUNT(*) FROM quote_requests WHERE archived_at IS NOT NULL"));
        $this->actingAsAdmin();
        $this->post("/admin/enquiries/quote/{$ids['q_new']}/archive");
        $this->post("/admin/enquiries/message/{$ids['m_new']}/replied");
        $rows = $this->db->query('SELECT action, subject FROM activity_log ORDER BY id')->fetchAll(\PDO::FETCH_NUM);
        $this->assertSame([['Archive', 'quote request'], ['Mark replied', 'message']], $rows);
    }

    public function test_the_dashboard_and_old_screens_still_work(): void
    {
        $this->actingAsAdmin();
        $ids = $this->seed();
        $this->assertStringContainsString('<b data-pending>1</b>', $this->get('/admin')->body);
        $this->assertSame(200, $this->get('/admin/quotes')->status);
        $this->assertSame(200, $this->get('/admin/messages')->status);
        $this->assertSame(200, $this->get("/admin/messages/{$ids['m_new']}")->status);
    }
}
