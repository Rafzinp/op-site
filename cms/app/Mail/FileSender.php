<?php
namespace Oslo\Mail;

/** Writes mail to a private folder instead of sending it (local development and testing). */
final class FileSender implements Sender
{
    public function __construct(private string $dir) {}

    public function send(Message $message): void
    {
        if (!is_dir($this->dir)) {
            mkdir($this->dir, 0700, true);
        }
        $text = "To: {$message->to}\nSubject: {$message->subject}\nReply-To: {$message->replyTo}\n\n{$message->text}\n";
        if (file_put_contents($this->dir . '/' . gmdate('Ymd-His-') . bin2hex(random_bytes(4)) . '.txt', $text) === false) {
            throw new \RuntimeException('Could not write the mail file.');
        }
    }
}
