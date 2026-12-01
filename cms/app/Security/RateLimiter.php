<?php
namespace Oslo\Security;

use DateTimeImmutable;
use DateTimeZone;
use Oslo\Db;
use PDO;

final class RateLimiter
{
    public function __construct(private PDO $db) {}

    /** Records one attempt. False when the limit for the window is already used up. */
    public function hit(string $bucket, string $key, int $max, int $windowSeconds, ?DateTimeImmutable $now = null): bool
    {
        $now = ($now ?? new DateTimeImmutable())->setTimezone(new DateTimeZone('UTC'));
        $hash = hash('sha256', $key);
        $since = $now->modify("-$windowSeconds seconds")->format('Y-m-d H:i:s');
        Db::run($this->db, 'DELETE FROM rate_limits WHERE bucket = ? AND key_hash = ? AND hit_at <= ?', [$bucket, $hash, $since]);
        $used = (int) Db::run($this->db, 'SELECT COUNT(*) FROM rate_limits WHERE bucket = ? AND key_hash = ?', [$bucket, $hash])->fetchColumn();
        if ($used >= $max) {
            return false;
        }
        Db::run($this->db, 'INSERT INTO rate_limits (bucket, key_hash, hit_at) VALUES (?, ?, ?)', [$bucket, $hash, $now->format('Y-m-d H:i:s')]);
        return true;
    }

    public function clear(string $bucket, string $key): void
    {
        Db::run($this->db, 'DELETE FROM rate_limits WHERE bucket = ? AND key_hash = ?', [$bucket, hash('sha256', $key)]);
    }
}
