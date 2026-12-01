<?php
namespace Oslo\Security;

use DateTimeImmutable;
use DateTimeZone;
use Oslo\Db;
use PDO;

/** Single-use, expiring link tokens. Only a hash is stored. */
final class Tokens
{
    public function __construct(private PDO $db) {}

    private static function stamp(?DateTimeImmutable $now, int $add = 0): string
    {
        return ($now ?? new DateTimeImmutable())->setTimezone(new DateTimeZone('UTC'))->modify("+$add seconds")->format('Y-m-d H:i:s');
    }

    public function issue(string $purpose, int $subjectId, int $ttlSeconds, ?DateTimeImmutable $now = null): string
    {
        $raw = bin2hex(random_bytes(32));
        Db::run($this->db, 'INSERT INTO tokens (token_hash, purpose, subject_id, expires_at) VALUES (?, ?, ?, ?)',
            [hash('sha256', $raw), $purpose, $subjectId, self::stamp($now, $ttlSeconds)]);
        return $raw;
    }

    public function peek(string $purpose, string $token, ?DateTimeImmutable $now = null): ?int
    {
        $id = Db::run($this->db, 'SELECT subject_id FROM tokens WHERE token_hash = ? AND purpose = ? AND used_at IS NULL AND expires_at >= ?',
            [hash('sha256', $token), $purpose, self::stamp($now)])->fetchColumn();
        return $id === false ? null : (int) $id;
    }

    public function consume(string $purpose, string $token, ?DateTimeImmutable $now = null): ?int
    {
        $id = $this->peek($purpose, $token, $now);
        if ($id === null) {
            return null;
        }
        // the conditional update makes a second, simultaneous use fail
        $claimed = Db::run($this->db, 'UPDATE tokens SET used_at = ? WHERE token_hash = ? AND used_at IS NULL', [self::stamp($now), hash('sha256', $token)]);
        return $claimed->rowCount() === 1 ? $id : null;
    }

    public function revoke(string $purpose, int $subjectId): void
    {
        Db::run($this->db, 'DELETE FROM tokens WHERE purpose = ? AND subject_id = ?', [$purpose, $subjectId]);
    }
}
