<?php
namespace Oslo\Tests;

use Oslo\Mail\FileSender;
use Oslo\Mail\Message;
use Oslo\Mail\Outbox;
use Oslo\Mail\Sender;

final class RecordingSender implements Sender
{
    public array $sent = [];
    public bool $fail = false;
    public ?\Closure $during = null;

    public function send(Message $message): void
    {
        if ($this->during) { ($this->during)(); }
        if ($this->fail) { throw new \RuntimeException('smtp down'); }
        $this->sent[] = $message;
    }
}

final class OutboxTest extends TestCase
{
    private function message(): Message
    {
        return new Message('a@example.test', 'Hello', "Body ✓", 'reply@example.test');
    }

    public function test_queued_mail_is_sent_once(): void
    {
        $outbox = new Outbox($this->db);
        $outbox->queue($this->message());
        $sender = new RecordingSender();
        $this->assertSame(['sent' => 1, 'failed' => 0], $outbox->flush($sender));
        $this->assertSame(['sent' => 0, 'failed' => 0], $outbox->flush($sender));
        $this->assertCount(1, $sender->sent);
        $this->assertSame('reply@example.test', $sender->sent[0]->replyTo);
    }

    public function test_failure_keeps_message_and_retries_up_to_5(): void
    {
        $outbox = new Outbox($this->db);
        $outbox->queue($this->message());
        $sender = new RecordingSender();
        $sender->fail = true;
        for ($i = 0; $i < 5; $i++) {
            $this->assertSame(1, $outbox->flush($sender)['failed'], "attempt $i");
        }
        $this->assertSame(['sent' => 0, 'failed' => 0], $outbox->flush($sender));
        $this->assertSame(1, $outbox->failedCount());
        $outbox->retryFailed();
        $sender->fail = false;
        $this->assertSame(1, $outbox->flush($sender)['sent']);
    }

    public function test_claimed_row_is_not_sent_by_a_second_flush(): void
    {
        $outbox = new Outbox($this->db);
        $outbox->queue($this->message());
        $first = new RecordingSender();
        $second = new RecordingSender();
        $first->during = fn () => $outbox->flush($second);
        $outbox->flush($first);
        $this->assertCount(1, $first->sent);
        $this->assertCount(0, $second->sent);
    }

    public function test_newline_in_recipient_or_subject_is_rejected(): void
    {
        foreach ([["a@example.test\r\nBcc: x@evil.test", 'Hi'], ['a@example.test', "Hi\nBcc: x@evil.test"]] as [$to, $subject]) {
            try {
                new Message($to, $subject, 'x');
                $this->fail('accepted a newline');
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_file_sender_writes_the_message(): void
    {
        (new FileSender($this->tmp . '/storage/mail'))->send($this->message());
        $files = glob($this->tmp . '/storage/mail/*.txt');
        $this->assertCount(1, $files);
        $this->assertStringContainsString('To: a@example.test', file_get_contents($files[0]));
    }
}
