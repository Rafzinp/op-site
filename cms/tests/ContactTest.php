<?php
namespace Oslo\Tests;

use Oslo\Data\Messages;
use Oslo\Http\Response;
use Oslo\Security\FormGuard;
use PHPUnit\Framework\Attributes\DataProvider;

final class ContactTest extends TestCase
{
    private const KEY = '11111111-2222-4333-8444-555555555555';

    private function send(array $over = []): Response
    {
        return $this->post('/contact.html', $over + [
            'name' => 'Sam Lee', 'email' => 'sam@example.test', 'company' => 'Cafe', 'topic' => 'Delivery', 'message' => 'When do you deliver?',
            'submission_key' => self::KEY, 'website' => '', 'started_at' => FormGuard::stamp($this->config, time() - 60),
        ]);
    }

    public function test_form_is_rendered_with_its_hidden_fields(): void
    {
        $body = $this->get('/contact.html')->body;
        foreach (['name="_csrf"', 'name="submission_key"', 'name="started_at"', 'name="website"', 'action="/contact.html"'] as $needed) {
            $this->assertStringContainsString($needed, $body);
        }
        $this->assertStringNotContainsString('onsubmit', $body);
    }

    public function test_valid_message_is_stored_mailed_and_redirects(): void
    {
        $r = $this->send();
        $this->assertSame([303, '/contact.html?sent=1'], [$r->status, $r->headers['Location']]);
        $this->assertSame(1, $this->count_('SELECT COUNT(*) FROM contact_messages WHERE read_at IS NULL'));
        $this->assertSame(2, $this->count_("SELECT COUNT(*) FROM email_outbox WHERE kind IN ('contact-team', 'contact-customer')"));
        $this->assertStringContainsString('we have your message', $this->get('/contact.html', ['sent' => '1'])->body);
    }

    public static function invalid(): array
    {
        return [[['name' => '']], [['email' => 'nope']], [['topic' => 'Spam']], [['message' => '']], [['message' => str_repeat('x', 4001)]], [['company' => str_repeat('x', 121)]]];
    }

    #[DataProvider('invalid')]
    public function test_invalid_field_redisplays_typed_values_escaped(array $over): void
    {
        $r = $this->send($over + ['company' => '"><script>alert(1)</script>']);
        $this->assertSame(422, $r->status);
        $this->assertStringNotContainsString('<script>alert(1)', $r->body);
        if (!isset($over['name'])) {
            $this->assertStringContainsString('value="Sam Lee"', $r->body);
        }
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM contact_messages'));
    }

    public function test_mail_failure_still_stores_the_message(): void
    {
        file_put_contents($this->tmp . '/storage/mail', 'x');
        $this->assertSame(303, $this->send()->status);
        $this->app->afterResponse();
        $this->assertSame(1, $this->count_('SELECT COUNT(*) FROM contact_messages'));
    }

    public function test_resubmitting_stores_once_and_spam_checks_apply(): void
    {
        $this->send();
        $this->assertSame(303, $this->send()->status);
        $this->assertSame(1, $this->count_('SELECT COUNT(*) FROM contact_messages'));
        $this->assertSame(422, $this->send(['submission_key' => '99999999-2222-4333-8444-555555555555', 'website' => 'x'])->status);
        for ($i = 0; $i < 4; $i++) {
            $this->send(['submission_key' => sprintf('00000000-0000-4000-8000-%012d', $i)]);
        }
        $this->assertSame(429, $this->send(['submission_key' => '00000000-0000-4000-8000-000000000042'])->status);
        $this->assertSame(5, $this->count_('SELECT COUNT(*) FROM contact_messages'));
    }

    public function test_messages_can_be_read_searched_and_deleted(): void
    {
        $this->send();
        $m = new Messages($this->db);
        $id = $this->count_('SELECT id FROM contact_messages');
        $this->assertSame(1, $m->unreadCount());
        $m->markRead($id, true);
        $this->assertSame([0, 1, 0], [$m->unreadCount(), count($m->list(false, 'sam')), count($m->list(true, ''))]);
        $m->delete($id);
        $this->assertSame([], $m->list(false, ''));
    }

    public function test_phone_link_follows_the_setting(): void
    {
        (new \Oslo\Data\Settings($this->db))->save(['contact.phone_1' => '+974 4000 0001']);
        $body = $this->get('/contact.html')->body;
        $this->assertStringContainsString('href="tel:+97440000001"', $body);
        $this->assertStringNotContainsString('+97444328420', $body);
    }
}
