<?php
namespace Oslo\Tests;

use Oslo\Google\GoogleError;
use Oslo\Google\Http;
use Oslo\Google\SearchConsole;

final class SearchConsoleTest extends TestCase
{
    private const SITE = 'https://example.test/';
    private const URL = 'https://www.googleapis.com/webmasters/v3/sites/https%3A%2F%2Fexample.test%2F/searchAnalytics/query';
    private $pair;
    private string $keyJson;
    /** @var list<array{method: string, url: string, headers: array, body: string}> */
    private array $calls = [];
    private array $reply = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->pair = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($this->pair, $pem);
        $this->keyJson = json_encode(['type' => 'service_account', 'client_email' => 'reader@project.iam.gserviceaccount.com', 'private_key' => $pem]);
        $test = $this;
        $this->app->http = new class($test) implements Http {
            public function __construct(private SearchConsoleTest $t) {}
            public function request(string $method, string $url, array $headers, string $body): array
            {
                return $this->t->fake($method, $url, $headers, $body);
            }
        };
    }

    public function fake(string $method, string $url, array $headers, string $body): array
    {
        $this->calls[] = compact('method', 'url', 'headers', 'body');
        if (isset($this->reply['transport'])) {
            throw new GoogleError($this->reply['transport']);
        }
        if ($url === 'https://oauth2.googleapis.com/token') {
            parse_str($body, $form);
            [, $c] = explode('.', $form['assertion']);
            $claims = json_decode(base64_decode(strtr($c, '-_', '+/')), true);
            return in_array($claims['scope'], ['https://www.googleapis.com/auth/webmasters.readonly', 'https://www.googleapis.com/auth/analytics.readonly'], true)
                ? ['status' => 200, 'body' => json_encode(['access_token' => 'tok-' . substr($claims['scope'], -8), 'expires_in' => 3600])]
                : ['status' => 400, 'body' => json_encode(['error' => 'invalid_scope'])];
        }
        if ($url === self::URL) {
            if (isset($this->reply['query'])) {
                return $this->reply['query'];
            }
            $dimensions = json_decode($body, true)['dimensions'] ?? [];
            return ['status' => 200, 'body' => json_encode($this->sample($dimensions[0] ?? ''))];
        }
        return ['status' => 404, 'body' => '{}'];
    }

    private function row(array $keys, int $clicks, int $impressions, float $ctr, float $position): array
    {
        return ($keys ? ['keys' => $keys] : []) + compact('clicks', 'impressions', 'ctr', 'position');
    }

    private function sample(string $dimension): array
    {
        return ['rows' => match ($dimension) {
            '' => [$this->row([], 321, 12345, 0.026, 8.4)],
            'date' => [$this->row(['2026-11-30'], 20, 800, 0.025, 8.1), $this->row(['2026-11-28'], 10, 500, 0.02, 9.0), $this->row(['2026-11-29'], 15, 600, 0.025, 8.6)],
            'query' => [$this->row(['paper cups qatar'], 55, 1200, 0.045, 3.2), $this->row(['<b>bold</b> query'], 4, 90, 0.04, 12.0)],
            'page' => [$this->row(['https://example.test/products.html'], 120, 4000, 0.03, 6.1)],
            'country' => [$this->row(['qat'], 300, 11000, 0.027, 8.0)],
            default => [],
        }];
    }

    private function connect(string $site = 'https://example.test', string $property = '')
    {
        return $this->post('/admin/google', ['key' => $this->keyJson, 'property' => $property, 'site' => $site]);
    }

    private function queryCalls(): int
    {
        return count(array_filter($this->calls, static fn ($c) => $c['url'] === self::URL));
    }

    public function test_it_asks_to_connect_until_a_key_and_property_are_saved(): void
    {
        $this->actingAsAdmin();
        $page = $this->get('/admin/search-console');
        $this->assertStringContainsString('Connect Google Search Console', $page->body);
        $this->post('/admin/google', ['key' => '', 'property' => '', 'site' => 'https://example.test']);
        $this->assertStringContainsString('Connect Google Search Console', $this->get('/admin/search-console')->body);
        $this->assertSame([], $this->calls);
    }

    public function test_connecting_saves_the_address_in_its_normal_form_and_tests_it(): void
    {
        $this->actingAsAdmin();
        $this->assertSame(303, $this->connect('https://example.test')->status);
        $this->assertSame(self::SITE, $this->db->query("SELECT value FROM settings WHERE name = 'google.search_console_site'")->fetchColumn());
        $this->assertStringContainsString('Search Console is connected.', $this->session->get('flash'));
        $this->assertSame('https://oauth2.googleapis.com/token', $this->calls[0]['url']);
        $this->assertContains('Authorization: Bearer tok-readonly', $this->calls[1]['headers']);
        $this->assertNotSame('', (string) $this->db->query("SELECT value FROM integrations")->fetchColumn());
    }

    public function test_the_property_address_is_checked(): void
    {
        $this->actingAsAdmin();
        foreach (['example.test', 'ftp://example.test/', 'javascript:alert(1)', 'sc-domain:', 'sc-domain:bad domain', 'https://', 'https://exa mple.test/', 'https://example.test/?q=1'] as $bad) {
            $this->assertSame(422, $this->post('/admin/google', ['key' => '', 'property' => '', 'site' => $bad])->status, $bad);
        }
        $this->assertSame([], $this->calls);
        $this->assertSame('sc-domain:example.test', SearchConsole::normalizeSite('SC-Domain:Example.test'));
        $this->assertSame('https://example.test/shop/', SearchConsole::normalizeSite('https://example.test/shop'));
        $this->assertSame(303, $this->post('/admin/google', ['key' => '', 'property' => '', 'site' => 'sc-domain:example.test'])->status);
    }

    public function test_numbers_charts_and_tables_are_shown_in_date_order_and_escaped(): void
    {
        $this->actingAsAdmin();
        $this->connect();
        $body = $this->get('/admin/search-console')->body;
        foreach (['321', '12,345', '2.6%', '8.4', 'paper cups qatar', '4.5%', '3.2', 'https://example.test/products.html', 'QAT', 'Clicks', 'Impressions'] as $text) {
            $this->assertStringContainsString($text, $body, $text);
        }
        $this->assertSame(2, substr_count($body, 'role="img"'));
        $this->assertStringContainsString('from Nov 28 to Nov 30', $body);
        $this->assertStringContainsString('&lt;b&gt;bold&lt;/b&gt; query', $body);
        $this->assertStringNotContainsString('<b>bold</b>', $body);
        $this->assertStringContainsString('about two days behind', $body);
    }

    public function test_it_asks_for_the_right_dates_and_dimensions(): void
    {
        $this->actingAsAdmin();
        $this->connect();
        $this->calls = [];
        $this->get('/admin/search-console', ['days' => '7', 'fresh' => '1']);
        $queries = array_map(static fn ($c) => json_decode($c['body'], true), array_values(array_filter($this->calls, static fn ($c) => $c['url'] === self::URL)));
        $this->assertCount(5, $queries);
        $this->assertSame([[], ['date'], ['query'], ['page'], ['country']], array_map(static fn ($q) => $q['dimensions'] ?? [], $queries));
        foreach ($queries as $q) {
            $this->assertSame(gmdate('Y-m-d', time() - 2 * 86400), $q['endDate']);
            $this->assertSame(gmdate('Y-m-d', time() - 8 * 86400), $q['startDate']);
        }
        $this->assertSame([1, 120, 10, 10, 8], array_column($queries, 'rowLimit'));
    }

    public function test_results_are_kept_for_an_hour_and_refresh_asks_google_again(): void
    {
        $this->actingAsAdmin();
        $this->connect();
        $this->calls = [];
        $this->get('/admin/search-console');
        $this->assertSame(5, $this->queryCalls());
        $this->assertStringContainsString('saved copy', $this->get('/admin/search-console')->body);
        $this->assertSame(5, $this->queryCalls());
        $this->get('/admin/search-console', ['days' => '90']);
        $this->assertSame(10, $this->queryCalls());
        $this->assertSame('/admin/search-console?days=28&fresh=1', $this->post('/admin/search-console/refresh', ['days' => '28'])->headers['Location']);
        $this->get('/admin/search-console', ['days' => '28', 'fresh' => '1']);
        $this->assertSame(15, $this->queryCalls());
        $this->db->exec("UPDATE google_cache SET fetched_at = UTC_TIMESTAMP() - INTERVAL 2 HOUR WHERE cache_key LIKE 'gsc:%'");
        $this->get('/admin/search-console');
        $this->assertSame(20, $this->queryCalls());
    }

    public function test_the_token_is_not_shared_with_analytics_and_odd_ranges_fall_back(): void
    {
        $this->actingAsAdmin();
        $this->connect();
        $this->calls = [];
        $this->get('/admin/search-console', ['days' => '9999', 'fresh' => '1']);
        $first = json_decode($this->calls[1]['body'], true);
        $this->assertSame(27, (int) round((strtotime($first['endDate']) - strtotime($first['startDate'])) / 86400));
        $this->assertSame(0, count(array_filter($this->calls, static fn ($c) => str_contains($c['url'], 'analyticsdata'))));
    }

    public function test_google_errors_are_explained_without_leaking_anything(): void
    {
        $this->actingAsAdmin();
        $this->connect();
        $this->db->exec('DELETE FROM google_cache');
        $this->reply['query'] = ['status' => 403, 'body' => json_encode(['error' => ['message' => 'User does not have sufficient permission for site.']])];
        $body = $this->get('/admin/search-console')->body;
        $this->assertStringContainsString('could not be read', $body);
        $this->assertStringContainsString('sufficient permission for site', $body);
        $this->assertStringContainsString('Users and permissions', $body);
        $this->assertStringNotContainsString('PRIVATE KEY', $body);
        $this->reply = ['transport' => 'Could not reach Google.'];
        $this->db->exec('DELETE FROM google_cache');
        $this->assertStringContainsString('Could not reach Google.', $this->get('/admin/search-console')->body);
    }

    public function test_a_failing_test_on_save_still_saves_and_says_why(): void
    {
        $this->actingAsAdmin();
        $this->reply['query'] = ['status' => 403, 'body' => json_encode(['error' => ['message' => 'Permission denied.']])];
        $this->assertSame(303, $this->connect()->status);
        $this->assertStringContainsString('Saved, but it is not working yet', $this->session->get('flash'));
        $this->assertStringContainsString('Search Console said: Permission denied.', $this->session->get('flash'));
        $this->assertSame(self::SITE, $this->db->query("SELECT value FROM settings WHERE name = 'google.search_console_site'")->fetchColumn());
    }

    public function test_one_key_serves_both_analytics_and_search_console(): void
    {
        $this->actingAsAdmin();
        $this->connect('https://example.test', '412345678');
        $this->assertSame(1, $this->count_('SELECT COUNT(*) FROM integrations'));
        $scopes = [];
        foreach ($this->calls as $c) {
            if ($c['url'] === 'https://oauth2.googleapis.com/token') {
                parse_str($c['body'], $form);
                $scopes[] = json_decode(base64_decode(strtr(explode('.', $form['assertion'])[1], '-_', '+/')), true)['scope'];
            }
        }
        sort($scopes);
        $this->assertSame(['https://www.googleapis.com/auth/analytics.readonly', 'https://www.googleapis.com/auth/webmasters.readonly'], $scopes);
        $this->assertSame(5, $this->queryCalls());
    }

    public function test_removing_the_key_stops_search_console_too(): void
    {
        $this->actingAsAdmin();
        $this->connect();
        $this->get('/admin/search-console');
        $this->post('/admin/google/disconnect');
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM google_cache'));
        $this->assertStringContainsString('Connect Google Search Console', $this->get('/admin/search-console')->body);
    }

    public function test_the_screen_needs_a_signed_in_admin_and_nothing_reaches_google(): void
    {
        $this->assertSame(302, $this->get('/admin/search-console')->status);
        $this->assertSame(302, $this->post('/admin/search-console/refresh', ['days' => '7'])->status);
        $this->assertSame(302, $this->connect()->status);
        $this->assertSame([], $this->calls);
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM integrations'));
    }

    public function test_refresh_is_in_the_activity_log(): void
    {
        $this->actingAsAdmin();
        $this->post('/admin/search-console/refresh', ['days' => '7']);
        $row = $this->db->query('SELECT action, subject FROM activity_log ORDER BY id DESC LIMIT 1')->fetch();
        $this->assertSame(['Refresh', 'search console'], array_values($row));
    }
}
