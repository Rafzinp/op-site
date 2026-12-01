<?php
namespace Oslo\Tests;

use Oslo\Mail\Message;
use Oslo\Mail\Outbox;
use Oslo\Mail\Sender;
use Oslo\Mail\SmtpSender;
use Oslo\Security\Csrf;
use Oslo\Security\FormGuard;

final class ReviewFixesTest extends TestCase
{
    private function quote(): array
    {
        return ['source' => 'drawer', 'submission_key' => FormGuard::newKey(), 'name' => 'Sam', 'phone' => '55000000', 'email' => '',
            'items' => '[]', 'note' => 'x', 'website' => '', 'started_at' => FormGuard::stamp($this->config, time() - 60)];
    }

    public function test_no_mail_is_sent_before_the_response_is_ready(): void
    {
        $this->assertSame(201, $this->post('/api/quote', $this->quote())->status);
        $this->assertSame(1, $this->count_("SELECT COUNT(*) FROM email_outbox WHERE status = 'pending' AND attempts = 0"));
        $this->app->afterResponse();
        $this->assertSame(1, $this->count_("SELECT COUNT(*) FROM email_outbox WHERE status = 'sent'"));
    }

    public function test_a_slow_mail_server_stops_the_batch_at_its_time_budget(): void
    {
        $outbox = new Outbox($this->db);
        for ($i = 0; $i < 4; $i++) {
            $outbox->queue(new Message('a@example.test', "n$i", 'x'));
        }
        $slow = new class implements Sender {
            public function send(Message $message): void { usleep(1_100_000); }
        };
        $this->assertSame(1, $outbox->flush($slow, 10, 1)['sent']);
        $this->assertSame(3, $this->count_("SELECT COUNT(*) FROM email_outbox WHERE status = 'pending'"));
    }

    public function test_smtp_gives_up_quickly(): void
    {
        $mailer = (new SmtpSender($this->config))->mailer();
        $this->assertLessThanOrEqual(5, $mailer->Timeout);
        $this->assertLessThanOrEqual(10, $mailer->getSMTPInstance()->Timelimit);
    }

    public function test_an_expired_session_can_fetch_a_new_token_and_retry(): void
    {
        $r = $this->get('/api/token');
        $this->assertSame(200, $r->status);
        $this->assertSame(Csrf::token($this->session), json_decode($r->body)->token);
        $this->assertSame('no-store', $r->headers['Cache-Control']);
    }

    public function test_an_expired_contact_form_comes_back_filled_in(): void
    {
        $r = $this->post('/contact.html', ['name' => 'Typed Name', 'email' => 'a@example.test', 'topic' => 'Delivery',
            'message' => 'A long message I typed', 'submission_key' => FormGuard::newKey(), '_csrf' => 'stale'], [], csrf: false);
        $this->assertSame(419, $r->status);
        $this->assertStringContainsString('value="Typed Name"', $r->body);
        $this->assertStringContainsString('A long message I typed', $r->body);
        $this->assertStringContainsString('Press Send again', $r->body);
        $this->assertStringContainsString('name="_csrf" value="' . Csrf::token($this->session) . '"', $r->body);
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM contact_messages'));
    }

    public function test_sessions_are_kept_private_and_long_enough_to_fill_a_form(): void
    {
        $dir = $this->tmp . '/storage/sessions';
        $code = 'require ' . var_export(dirname(__DIR__) . '/vendor/autoload.php', true) . ';'
            . '$s = new Oslo\Security\NativeSession(false, ' . var_export($dir, true) . '); $s->set("a", 1);'
            . 'echo ini_get("session.gc_maxlifetime"), "|", session_save_path();';
        $this->assertSame("14400|$dir", shell_exec(PHP_BINARY . ' -r ' . escapeshellarg($code)));
    }

    public function test_pages_load_the_request_rules_before_the_drawer(): void
    {
        $body = $this->get('/')->body;
        $this->assertLessThan(strpos($body, 'request-drawer.js'), (int) strpos($body, 'request-rules.js') ?: PHP_INT_MAX);
    }
}
