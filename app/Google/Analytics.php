<?php
namespace Oslo\Google;

use Oslo\Db;
use Oslo\Http\App;

/** Visitors and page views from the Google Analytics 4 Data API, kept for an hour so the screen is quick and Google is not asked on every visit. */
final class Analytics
{
    public const RANGES = [7, 28, 90];
    private const TTL = 3600;
    private const SCOPE = 'https://www.googleapis.com/auth/analytics.readonly';

    /** @return array{data: array<string,mixed>, fetched_at: int, cached: bool} */
    public static function report(App $app, string $property, int $days, bool $force = false): array
    {
        $days = in_array($days, self::RANGES, true) ? $days : 28;
        $cacheKey = "analytics:$property:$days";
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
        $range = [['startDate' => "{$days}daysAgo", 'endDate' => 'today']];
        $request = static fn (array $dimensions, array $metrics, array $extra = []): array => ['dateRanges' => $range]
            + ($dimensions ? ['dimensions' => array_map(static fn ($n) => ['name' => $n], $dimensions)] : [])
            + ['metrics' => array_map(static fn ($n) => ['name' => $n], $metrics)] + $extra;
        $body = ['requests' => [
            $request([], ['activeUsers', 'sessions', 'screenPageViews', 'engagementRate', 'averageSessionDuration']),
            $request(['date'], ['activeUsers', 'screenPageViews'], ['orderBys' => [['dimension' => ['dimensionName' => 'date']]], 'limit' => 120]),
            $request(['pagePath'], ['screenPageViews'], ['orderBys' => [['metric' => ['metricName' => 'screenPageViews'], 'desc' => true]], 'limit' => 10]),
            $request(['sessionDefaultChannelGroup'], ['sessions'], ['orderBys' => [['metric' => ['metricName' => 'sessions'], 'desc' => true]], 'limit' => 8]),
            $request(['country'], ['activeUsers'], ['orderBys' => [['metric' => ['metricName' => 'activeUsers'], 'desc' => true]], 'limit' => 8]),
        ]];
        $reply = $app->http()->request('POST', 'https://analyticsdata.googleapis.com/v1beta/properties/' . rawurlencode($property) . ':batchRunReports',
            ['Authorization: Bearer ' . $token, 'Content-Type: application/json'], json_encode($body));
        $data = json_decode($reply['body'], true);
        if ($reply['status'] !== 200 || !is_array($data)) {
            $why = is_array($data) ? (string) ($data['error']['message'] ?? '') : '';
            throw new GoogleError('Google Analytics said' . ($why !== '' ? ': ' . mb_substr($why, 0, 300) : " (error {$reply['status']}).")
                . ($reply['status'] === 403 ? ' Check that the service account email was added to the property as a Viewer.' : ''));
        }
        $parsed = self::parse($data);
        Db::run($app->db, 'INSERT INTO google_cache (cache_key, payload, fetched_at) VALUES (?, ?, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE payload = VALUES(payload), fetched_at = VALUES(fetched_at)', [$cacheKey, json_encode($parsed)]);
        return ['data' => $parsed, 'fetched_at' => $app->time(), 'cached' => false];
    }

    /** @return array<string,mixed> */
    public static function parse(array $response): array
    {
        $reports = $response['reports'] ?? [];
        $rows = static fn (int $i): array => $reports[$i]['rows'] ?? [];
        $metric = static fn (array $row, int $n): float => (float) ($row['metricValues'][$n]['value'] ?? 0);
        $dimension = static fn (array $row): string => (string) ($row['dimensionValues'][0]['value'] ?? '');

        $first = $rows(0)[0] ?? [];
        $daily = [];
        foreach ($rows(1) as $r) {
            $d = $dimension($r);
            $daily[] = ['date' => preg_match('/^(\d{4})(\d{2})(\d{2})$/', $d, $m) ? "$m[1]-$m[2]-$m[3]" : $d, 'users' => (int) $metric($r, 0), 'views' => (int) $metric($r, 1)];
        }
        $list = static fn (int $i): array => array_map(static fn (array $r): array => ['label' => $dimension($r) ?: '(not set)', 'value' => (int) $metric($r, 0)], $rows($i));
        return [
            'totals' => ['users' => (int) $metric($first, 0), 'sessions' => (int) $metric($first, 1), 'views' => (int) $metric($first, 2), 'engagement' => $metric($first, 3), 'duration' => $metric($first, 4)],
            'daily' => $daily, 'pages' => $list(2), 'channels' => $list(3), 'countries' => $list(4),
        ];
    }
}
