<?php
namespace Oslo\Mail;

use Oslo\Config;

final class Senders
{
    public static function fromConfig(Config $config): Sender
    {
        return $config->get('mail.driver', 'file') === 'smtp'
            ? new SmtpSender($config)
            : new FileSender($config->get('app.storage') . '/mail');
    }
}
