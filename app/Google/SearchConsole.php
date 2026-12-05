<?php
namespace Oslo\Google;

use Oslo\Db;
use Oslo\Http\App;

/** How the site appears in Google Search (clicks, impressions, queries, pages), from the Search Console API, kept for an hour. */
final class SearchConsole
{
    public const RANGES = [7, 28, 90];
    private const TTL = 3600;
    private const SCOPE = 'https://www.googleapis.com/auth/webmasters.readonly';
    /** Search Console data is about two days behind, so the range ends then. */
    private const LAG_DAYS = 2;

    /** "https://oslopack.com" -> "https://oslopack.com/"; "sc-domain:oslopack.com" is kept. Null when it is neither. */
    public static function normalizeSite(string $site): ?string
    {
        $site = trim($site);
        if (preg_match('/^sc-domain:[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/i', $site)) {
            return strtolower($site);
        }
        if (preg_match('#^https?://[^\s/?\#]+(/[^\s?\#]*)?$#i', $site) && strlen($site) <= 200) {
            return str_ends_with($site, '/') ? $site : $site . '/';
        }
        return null;
    }

    /** @return array{data: array<string,mixed>, fetched_at: int, cached: bool} */
    public static function report(App $app, string $site, int $days, bool $force = false): array
    {
        $days = in_array($days, self::RANGES, true) ? $days : 28;
        $cacheKey = 'gsc:' . hash('sha256', $site) . ":$days";
        if (!$force) {
            $row = Db::run($app->db, 'SELECT payload, UNIX_TIMESTAMP(fetched_at) AS at FROM google_cache WHERE cache_key = ?', [$cacheKey])->fetch();
            $cached = $row ? json_decode($row['payload'], true) : null;
            if (is_array($cached) && $app->time() - (int) $row['at'] < self::TTL) {
                return ['data' => $cached, 'fetched_at' => (int) $row['at'], 'cached' => true];
            }
        }
        $key = (new Connection($app->db, $app->config))->key();
        if ($key === null) {
            throw new GoogleError('No Google key is saved.');
        }
        $token = ServiceAccount::token($app, $key, self::SCOPE);
        $end = gmdate('Y-m-d', $app->time() - self::LAG_DAYS * 86400);
        $start = gmdate('Y-m-d', $app->time() - (self::LAG_DAYS + $days - 1) * 86400);
        $query = fn (array $dimensions, int $limit) => self::query($app, $site, $token, ['startDate' => $start, 'endDate' => $end, 'dimensions' => $dimensions, 'rowLimit' => $limit]);
        $parsed = self::parse([
            'totals' => $query([], 1), 'daily' => $query(['date'], 120), 'queries' => $query(['query'], 10), 'pages' => $query(['page'], 10), 'countries' => $query(['country'], 8),
        ]) + ['from' => $start, 'to' => $end];
        Db::run($app->db, 'INSERT INTO google_cache (cache_key, payload, fetched_at) VALUES (?, ?, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE payload = VALUES(payload), fetched_at = VALUES(fetched_at)', [$cacheKey, json_encode($parsed)]);
        return ['data' => $parsed, 'fetched_at' => $app->time(), 'cached' => false];
    }

    private static function query(App $app, string $site, string $token, array $body): array
    {
        if (!$body['dimensions']) {
            unset($body['dimensions']);
        }
        $reply = $app->http()->request('POST', 'https://www.googleapis.com/webmasters/v3/sites/' . rawurlencode($site) . '/searchAnalytics/query',
            ['Authorization: Bearer ' . $token, 'Content-Type: application/json'], json_encode($body));
        $data = json_decode($reply['body'], true);
        if ($reply['status'] !== 200 || !is_array($data)) {
            $why = is_array($data) ? (string) ($data['error']['message'] ?? '') : '';
            throw new GoogleError('Search Console said' . ($why !== '' ? ': ' . mb_substr($why, 0, 300) : " (error {$reply['status']}).")
                . (in_array($reply['status'], [401, 403, 404], true) ? ' Check that the service account email was added in Search Console under Settings, Users and permissions, and that the property address matches.' : ''));
        }
        return $data;
    }

    /** @param array<string,array<string,mixed>> $responses @return array<string,mixed> */
    public static function parse(array $responses): array
    {
        $rows = static fn (string $name): array => $responses[$name]['rows'] ?? [];
        $row = static fn (array $r): array => ['clicks' => (int) ($r['clicks'] ?? 0), 'impressions' => (int) ($r['impressions'] ?? 0), 'ctr' => (float) ($r['ctr'] ?? 0), 'position' => (float) ($r['position'] ?? 0)];
        $list = static fn (string $name): array => array_map(static fn (array $r): array => ['label' => (string) ($r['keys'][0] ?? '') ?: '(not set)'] + $row($r), $rows($name));
        $daily = array_map(static fn (array $r): array => ['date' => (string) ($r['keys'][0] ?? '')] + $row($r), $rows('daily'));
        usort($daily, static fn ($a, $b) => strcmp($a['date'], $b['date']));
        return ['totals' => $row($rows('totals')[0] ?? []), 'daily' => $daily, 'queries' => $list('queries'), 'pages' => $list('pages'), 'countries' => $list('countries')];
    }
}
