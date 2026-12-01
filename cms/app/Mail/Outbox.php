<?php
namespace Oslo\Mail;

use Oslo\Db;
use PDO;

final class Outbox
{
    private const MAX_ATTEMPTS = 5;
    private const CLAIMABLE = "(status = 'pending' OR (status = 'sending' AND claimed_at < (UTC_TIMESTAMP() - INTERVAL 10 MINUTE)))";

    public function __construct(private PDO $db) {}

    public function queue(Message $message): int
    {
        Db::run($this->db, 'INSERT INTO email_outbox (kind, recipient, subject, body, reply_to) VALUES (?, ?, ?, ?, ?)',
            [$message->kind, $message->to, $message->subject, $message->text, $message->replyTo]);
        return (int) $this->db->lastInsertId();
    }

    /**
     * No new message is started once $budgetSeconds have passed; the rest stay queued.
     * @return array{sent: int, failed: int}
     */
    public function flush(Sender $sender, int $limit = 20, ?int $budgetSeconds = null): array
    {
        $started = microtime(true);
        $result = ['sent' => 0, 'failed' => 0];
        $ids = $this->db->query('SELECT id FROM email_outbox WHERE ' . self::CLAIMABLE . ' ORDER BY id LIMIT ' . max(1, $limit))->fetchAll(PDO::FETCH_COLUMN);
        foreach ($ids as $id) {
            if ($budgetSeconds !== null && microtime(true) - $started >= $budgetSeconds) {
                break;
            }
            $claim = Db::run($this->db, "UPDATE email_outbox SET status = 'sending', claimed_at = UTC_TIMESTAMP() WHERE id = ? AND " . self::CLAIMABLE, [$id]);
            if ($claim->rowCount() !== 1) {
                continue;
            }
            $row = Db::run($this->db, 'SELECT * FROM email_outbox WHERE id = ?', [$id])->fetch();
            try {
                $sender->send(new Message($row['recipient'], $row['subject'], $row['body'], $row['reply_to'], $row['kind']));
                Db::run($this->db, "UPDATE email_outbox SET status = 'sent', sent_at = UTC_TIMESTAMP(), last_error = NULL WHERE id = ?", [$id]);
                $result['sent']++;
            } catch (\Throwable $e) {
                Db::run($this->db, "UPDATE email_outbox SET attempts = attempts + 1, status = IF(attempts >= ?, 'failed', 'pending'), last_error = ? WHERE id = ?",
                    [self::MAX_ATTEMPTS, mb_substr($e->getMessage(), 0, 500), $id]);
                $result['failed']++;
            }
        }
        return $result;
    }

    public function failedCount(): int
    {
        return (int) $this->db->query("SELECT COUNT(*) FROM email_outbox WHERE status = 'failed'")->fetchColumn();
    }

    public function retryFailed(): void
    {
        $this->db->exec("UPDATE email_outbox SET status = 'pending', attempts = 0 WHERE status = 'failed'");
    }
}
