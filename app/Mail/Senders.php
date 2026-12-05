<?php
namespace Oslo\Mail;

use Oslo\Config;
use Oslo\Data\Settings;
use Oslo\Db;
use Oslo\Google\Secrets;
use PDO;

final class Senders
{
    /**
     * The mail settings saved in the admin win over config.php when a host is set there.
     * Without a database (or without a saved host) config.php decides, as before.
     */
    public static function fromConfig(Config $config, ?PDO $db = null): Sender
    {
        if ($db !== null) {
            $s = (new Settings($db))->all();
            if (($s['mail.host'] ?? '') !== '') {
                $stored = Db::run($db, "SELECT value FROM integrations WHERE name = 'mail.password'")->fetchColumn();
                $mail = ['driver' => 'smtp', 'host' => $s['mail.host'], 'port' => (int) ($s['mail.port'] ?: 587), 'encryption' => $s['mail.encryption'] === 'none' ? '' : $s['mail.encryption'],
                    'user' => $s['mail.user'] ?? '', 'password' => $stored ? (string) Secrets::decrypt($config, (string) $stored) : '']
                    + ($s['mail.from'] !== '' ? ['from' => $s['mail.from']] : []) + ($s['mail.from_name'] !== '' ? ['from_name' => $s['mail.from_name']] : []);
                return new SmtpSender($config->withMail($mail));
            }
            if (($s['mail.from'] ?? '') !== '' || ($s['mail.from_name'] ?? '') !== '') {
                $config = $config->withMail(array_filter(['from' => $s['mail.from'], 'from_name' => $s['mail.from_name']], static fn ($v) => $v !== ''));
            }
        }
        return $config->get('mail.driver', 'file') === 'smtp'
            ? new SmtpSender($config)
            : new FileSender($config->get('app.storage') . '/mail');
    }
}
