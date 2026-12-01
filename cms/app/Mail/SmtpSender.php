<?php
namespace Oslo\Mail;

use Oslo\Config;
use PHPMailer\PHPMailer\PHPMailer;

final class SmtpSender implements Sender
{
    public function __construct(private Config $config) {}

    public function send(Message $message): void
    {
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = (string) $this->config->get('mail.host');
        $mail->Port = (int) $this->config->get('mail.port', 587);
        $mail->SMTPAuth = $this->config->get('mail.user') !== '';
        $mail->Username = (string) $this->config->get('mail.user');
        $mail->Password = (string) $this->config->get('mail.password');
        $mail->SMTPSecure = (string) $this->config->get('mail.encryption', 'tls');
        $mail->Timeout = 10;
        $mail->CharSet = 'UTF-8';
        $mail->setFrom((string) $this->config->get('mail.from'), (string) $this->config->get('mail.from_name', 'oslopack'));
        $mail->addAddress($message->to);
        if ($message->replyTo) {
            $mail->addReplyTo($message->replyTo);
        }
        $mail->Subject = $message->subject;
        $mail->Body = $message->text;
        $mail->send();
    }
}
