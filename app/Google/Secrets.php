<?php
namespace Oslo\Google;

use Oslo\Config;

/** Encrypts what is stored for Google (the service account key, access tokens) with a key derived from app.key. */
final class Secrets
{
    public static function encrypt(Config $config, string $plain): string
    {
        $iv = random_bytes(12);
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', self::key($config), OPENSSL_RAW_DATA, $iv, $tag);
        if ($cipher === false) {
            throw new \RuntimeException('Could not encrypt.');
        }
        return base64_encode($iv . $tag . $cipher);
    }

    public static function decrypt(Config $config, string $stored): ?string
    {
        $raw = base64_decode($stored, true);
        if ($raw === false || strlen($raw) < 29) {
            return null;
        }
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', self::key($config), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
        return $plain === false ? null : $plain;
    }

    private static function key(Config $config): string
    {
        return hash('sha256', 'google-secrets|' . $config->get('app.key'), true);
    }
}
