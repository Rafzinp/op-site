<?php
namespace Oslo\Tests;

use Oslo\Data\Messages;
use Oslo\Data\Quotes;
use Oslo\Mail\Message;
use Oslo\Mail\Outbox;

final class AdminInboxTest extends TestCase
{
    private const EVIL = '<script>alert(1)</script>';
    private int $quote;
    private int $message;

    protected function setUp(): void
    {
        parent::setUp();
        $file = str_repeat('a', 32) . '.pdf';
        mkdir($this->tmp . '/storage/artwork', 0700, true);
        file_put_contents($this->tmp . '/storage/artwork/' . $file, '%PDF-secret');
        [$this->quote] = (new Quotes($this->db))->insert([
            'submission_key' => '00000000-0000-4000-8000-000000000001', 'source' => 'form', 'name' => self::EVIL, 'company' => self::EVIL,
            'email' => 'a@example.test', 'phone' => '55000000', 'area' => self::EVIL, 'note' => self::EVIL, 'artwork_path' => $file,
            'artwork_name' => "logo\"\r\nX: y.pdf",
        ], [['product_id' => null, 'name' => self::EVIL, 'size' => '', 'option' => '', 'quantity' => 2, 'unit_price' => null]]);
        $this->message = (new Messages($this->db))->insert(['submission_key' => '00000000-0000-4000-8000-000000000002', 'name' => self::EVIL,
            'email' => 'b@example.test', 'company' => '', 'topic' => 'Delivery', 'message' => self::EVIL]);
    }

    public function test_signed_out_gets_no_artwork_and_no_public_url_reaches_it(): void
    {
        $r = $this->get("/admin/quotes/{$this->quote}/artwork");
        $this->assertSame([302, '', null], [$r->status, $r->body, $r->file]);
        $this->assertSame(404, $this->get('/storage/artwork/' . str_repeat('a', 32) . '.pdf')->status);
        $this->assertSame([], glob($this->tmp . '/public/*/' . str_repeat('a', 32) . '.pdf'));
    }

    public function test_signed_in_admin_downloads_artwork_as_an_attachment(): void
    {
        $this->actingAsAdmin();
        $r = $this->get("/admin/quotes/{$this->quote}/artwork");
        $this->assertSame(200, $r->status);
        $this->assertStringStartsWith('attachment;', $r->headers['Content-Disposition']);
        $this->assertDoesNotMatchRegularExpression('/[\r\n]/', $r->headers['Content-Disposition']);
        $this->assertSame('application/octet-stream', $r->headers['Content-Type']);
        $this->assertSame('%PDF-secret', file_get_contents($r->file));
        $this->assertSame(404, $this->get('/admin/quotes/999/artwork')->status);
    }

    public function test_submitted_script_text_is_escaped_everywhere(): void
    {
        $this->actingAsAdmin();
        foreach (['/admin', '/admin/quotes', "/admin/quotes/{$this->quote}", '/admin/messages', "/admin/messages/{$this->message}"] as $path) {
            $r = $this->get($path);
            $this->assertSame(200, $r->status, $path);
            $this->assertStringNotContainsString(self::EVIL, $r->body, $path);
        }
    }

    public function test_status_and_total_are_validated(): void
    {
        $this->actingAsAdmin();
        $url = "/admin/quotes/{$this->quote}";
        foreach ([['Lost', ''], ['Quoted', '-5'], ['Quoted', 'abc']] as [$status, $total]) {
            $this->assertSame(422, $this->post($url, ['status' => $status, 'quoted_total' => $total])->status, "$status $total");
        }
        $this->assertSame(303, $this->post($url, ['status' => 'Quoted', 'quoted_total' => '1500.50'])->status);
        $this->assertSame(['Quoted', '1500.50'], array_values(array_intersect_key((new Quotes($this->db))->find($this->quote), ['status' => 1, 'quoted_total' => 1])));
        $this->post($url, ['status' => 'Delivered', 'quoted_total' => '']);
        $this->assertNull((new Quotes($this->db))->find($this->quote)['quoted_total']);
    }

    public function test_dashboard_counts_match_and_opening_a_message_marks_it_read(): void
    {
        $this->actingAsAdmin();
        $body = $this->get('/admin')->body;
        $this->assertStringContainsString('<b data-pending>1</b>', $body);
        $this->assertStringContainsString('<b data-unread>1</b>', $body);
        $this->get("/admin/messages/{$this->message}");
        $this->assertStringContainsString('<b data-unread>0</b>', $this->get('/admin')->body);
        $this->post("/admin/messages/{$this->message}/read", ['read' => '0']);
        $this->assertSame(1, (new Messages($this->db))->unreadCount());
    }

    public function test_delete_needs_a_signed_in_post_with_csrf_and_removes_the_file(): void
    {
        $url = "/admin/quotes/{$this->quote}/delete";
        $this->post($url);
        $this->actingAsAdmin();
        $this->assertSame(404, $this->get($url)->status);
        $this->assertSame(419, $this->post($url, [], [], csrf: false)->status);
        $this->assertSame(1, $this->count_('SELECT COUNT(*) FROM quote_requests'));
        $this->assertSame(303, $this->post($url)->status);
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM quote_requests'));
        $this->assertSame([], glob($this->tmp . '/storage/artwork/*'));
        $this->assertSame(303, $this->post("/admin/messages/{$this->message}/delete")->status);
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM contact_messages'));
    }

    public function test_dashboard_sends_waiting_mail_and_retries_failed_mail(): void
    {
        $this->actingAsAdmin();
        (new Outbox($this->db))->queue(new Message('a@example.test', 'One', 'x'));
        $this->db->exec("INSERT INTO email_outbox (recipient, subject, body, status, attempts) VALUES ('b@example.test', 'Two', 'y', 'failed', 5)");
        $body = $this->get('/admin')->body;
        $this->assertStringContainsString('<b data-failed>1</b>', $body);
        $this->app->afterResponse();
        $this->assertSame(1, $this->count_("SELECT COUNT(*) FROM email_outbox WHERE status = 'sent'"));
        $this->assertSame(303, $this->post('/admin/mail/retry')->status);
        $this->app->afterResponse();
        $this->assertSame(2, $this->count_("SELECT COUNT(*) FROM email_outbox WHERE status = 'sent'"));
    }
}
