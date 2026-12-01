<?php
namespace Oslo\Mail;

final class Message
{
    public function __construct(
        public readonly string $to,
        public readonly string $subject,
        public readonly string $text,
        public readonly ?string $replyTo = null,
        public readonly string $kind = '',
    ) {
        foreach ([$to, $subject, (string) $replyTo] as $header) {
            if (preg_match('/[\r\n]/', $header)) {
                throw new \InvalidArgumentException('Line breaks are not allowed in email headers.');
            }
        }
    }
}
