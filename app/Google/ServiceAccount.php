<?php
namespace Oslo\Google;

use Oslo\Db;
use Oslo\Http\App;

/** Signs in to Google as the service account and keeps the short-lived access token. */
final class ServiceAccount
{
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    public static function token(App $app, array $key, string $scope): string
    {
        $cacheKey = 'token:' . hash('sha256', $key['client_email'] . '|' . $scope);
        $row = Db::run($app->db, 'SELECT payload FROM google_cache WHERE cache_key = ?', [$cacheKey])->fetchColumn();
        if ($row && ($plain = Secrets::decrypt($app->config, (string) $row)) && ($cached = json_decode($plain, true)) && ($cached['expires'] ?? 0) > $app->time() + 60) {
            return (string) $cached['token'];
        }
        $now = $app->time();
        $b64 = static fn (string $s): string => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        $unsigned = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])) . '.' . $b64(json_encode([
            'iss' => $key['client_email'], 'scope' => $scope, 'aud' => self::TOKEN_URL, 'iat' => $now, 'exp' => $now + 3600,
        ]));
        if (!openssl_sign($unsigned, $signature, openssl_pkey_get_private($key['private_key']), OPENSSL_ALGO_SHA256)) {
            throw new GoogleError('The saved key could not sign in. Paste the key file again.');
        }
        $reply = $app->http()->request('POST', self::TOKEN_URL, ['Content-Type: application/x-www-form-urlencoded'],
            http_build_query(['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $unsigned . '.' . $b64($signature)]));
        $data = json_decode($reply['body'], true);
        if ($reply['status'] !== 200 || !is_array($data) || empty($data['access_token'])) {
            $why = is_array($data) ? (string) ($data['error_description'] ?? $data['error'] ?? '') : '';
            throw new GoogleError('Google did not accept the key' . ($why !== '' ? ': ' . mb_substr($why, 0, 200) : '.'));
        }
        $expires = $now + (int) ($data['expires_in'] ?? 3600);
        Db::run($app->db, 'INSERT INTO google_cache (cache_key, payload, fetched_at) VALUES (?, ?, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE payload = VALUES(payload), fetched_at = VALUES(fetched_at)',
            [$cacheKey, Secrets::encrypt($app->config, json_encode(['token' => $data['access_token'], 'expires' => $expires]))]);
        return (string) $data['access_token'];
    }
}
