<?php
namespace Oslo\Google;

use Oslo\Config;
use Oslo\Data\Settings;
use Oslo\Db;
use PDO;

/** The saved Google service account key and the Analytics property it reads. */
final class Connection
{
    public function __construct(private PDO $db, private Config $config) {}

    /** @return array{0: ?array<string,mixed>, 1: ?string} the key, or null and a message in plain words */
    public static function parseKey(string $json): array
    {
        if (strlen($json) > 20000) {
            return [null, 'That file is too large to be a service account key.'];
        }
        $key = json_decode($json, true);
        if (!is_array($key) || ($key['type'] ?? '') !== 'service_account') {
            return [null, 'Paste the whole JSON key file from Google Cloud. It should contain "type": "service_account".'];
        }
        if (!filter_var($key['client_email'] ?? '', FILTER_VALIDATE_EMAIL)) {
            return [null, 'The key has no valid "client_email".'];
        }
        $private = (string) ($key['private_key'] ?? '');
        if (!str_starts_with($private, '-----BEGIN PRIVATE KEY-----') || !openssl_pkey_get_private($private)) {
            return [null, 'The "private_key" in this file is not valid.'];
        }
        return [$key, null];
    }

    public function key(): ?array
    {
        $stored = Db::run($this->db, "SELECT value FROM integrations WHERE name = 'google.service_account'")->fetchColumn();
        $plain = $stored ? Secrets::decrypt($this->config, (string) $stored) : null;
        $key = $plain === null ? null : json_decode($plain, true);
        return is_array($key) ? $key : null;
    }

    public function email(): string
    {
        return (string) ($this->key()['client_email'] ?? '');
    }

    public function saveKey(array $key): void
    {
        Db::run($this->db, "INSERT INTO integrations (name, value) VALUES ('google.service_account', ?) ON DUPLICATE KEY UPDATE value = VALUES(value)",
            [Secrets::encrypt($this->config, json_encode($key, JSON_UNESCAPED_SLASHES))]);
        $this->db->exec('DELETE FROM google_cache');
    }

    public function removeKey(): void
    {
        $this->db->exec("DELETE FROM integrations WHERE name = 'google.service_account'");
        $this->db->exec('DELETE FROM google_cache');
    }

    public function property(): string
    {
        return (new Settings($this->db))->get('google.analytics_property');
    }

    public function searchConsoleSite(): string
    {
        return (new Settings($this->db))->get('google.search_console_site');
    }

    public function searchConsoleReady(): bool
    {
        return $this->searchConsoleSite() !== '' && $this->key() !== null;
    }

    public function analyticsReady(): bool
    {
        return $this->property() !== '' && $this->key() !== null;
    }
}
