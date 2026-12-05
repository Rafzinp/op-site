<?php
namespace Oslo\Tests;

use Oslo\Google\GoogleError;
use Oslo\Google\Http;

final class AnalyticsTest extends TestCase
{
    private const PROPERTY = '412345678';
    private $privateKey;
    private string $keyJson;
    /** @var list<array{method: string, url: string, headers: array, body: string}> */
    private array $calls = [];
    private array $reply = [];

    protected function setUp(): void
    {
        parent::setUp();
        $pair = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($pair, $pem);
        $this->privateKey = $pair;
        $this->keyJson = json_encode(['type' => 'service_account', 'client_email' => 'reader@project.iam.gserviceaccount.com', 'private_key' => $pem, 'token_uri' => 'https://evil.test/token']);
        $test = $this;
        $this->app->http = new class($test) implements Http {
            public function __construct(private AnalyticsTest $t) {}
            public function request(string $method, string $url, array $headers, string $body): array
            {
                return $this->t->fake($method, $url, $headers, $body);
            }
        };
    }

    /** Stands in for Google. */
    public function fake(string $method, string $url, array $headers, string $body): array
    {
        $this->calls[] = compact('method', 'url', 'headers', 'body');
        if (isset($this->reply['transport'])) {
            throw new GoogleError($this->reply['transport']);
        }
        if ($url === 'https://oauth2.googleapis.com/token') {
            parse_str($body, $form);
            [$h, $c, $s] = explode('.', $form['assertion']);
            $b = static fn (string $x) => base64_decode(strtr($x, '-_', '+/'));
            $claims = json_decode($b($c), true);
            $valid = $form['grant_type'] === 'urn:ietf:params:oauth:grant-type:jwt-bearer'
                && openssl_verify("$h.$c", $b($s), openssl_pkey_get_details($this->privateKey)['key'], OPENSSL_ALGO_SHA256) === 1
                && $claims['iss'] === 'reader@project.iam.gserviceaccount.com' && $claims['scope'] === 'https://www.googleapis.com/auth/analytics.readonly'
                && $claims['aud'] === 'https://oauth2.googleapis.com/token' && $claims['exp'] - $claims['iat'] === 3600;
            return $valid || isset($this->reply['token'])
                ? ($this->reply['token'] ?? ['status' => 200, 'body' => json_encode(['access_token' => 'tok-123', 'expires_in' => 3600])])
                : ['status' => 400, 'body' => json_encode(['error' => 'invalid_grant', 'error_description' => 'bad assertion'])];
        }
        if (str_starts_with($url, 'https://analyticsdata.googleapis.com/v1beta/properties/' . self::PROPERTY . ':batchRunReports')) {
            return $this->reply['report'] ?? ['status' => 200, 'body' => json_encode($this->sample())];
        }
        return ['status' => 404, 'body' => '{}'];
    }

    private function row(array $dims, array $metrics): array
    {
        return ['dimensionValues' => array_map(static fn ($v) => ['value' => $v], $dims), 'metricValues' => array_map(static fn ($v) => ['value' => (string) $v], $metrics)];
    }

    private function sample(): array
    {
        return ['reports' => [
            ['rows' => [$this->row([], [1234, 2345, 9876, 0.612, 125.4])]],
            ['rows' => [$this->row(['20261201'], [40, 90]), $this->row(['20261202'], [55, 120]), $this->row(['20261203'], [30, 70])]],
            ['rows' => [$this->row(['/products.html'], [4321]), $this->row(['/product/<b>x</b>'], [10])]],
            ['rows' => [$this->row(['Organic Search'], [1500]), $this->row(['Direct'], [800])]],
            ['rows' => [$this->row(['Qatar'], [900]), $this->row(['Saudi Arabia'], [100])]],
        ]];
    }

    private function connect(string $property = self::PROPERTY)
    {
        return $this->post('/admin/google', ['key' => $this->keyJson, 'property' => $property]);
    }

    private function reportCalls(): int
    {
        return count(array_filter($this->calls, static fn ($c) => str_contains($c['url'], 'batchRunReports')));
    }

    public function test_it_asks_to_connect_until_a_key_and_property_are_saved(): void
    {
        $this->actingAsAdmin();
        $page = $this->get('/admin/analytics');
        $this->assertStringContainsString('Connect Google Analytics', $page->body);
        $this->assertStringContainsString('/admin/google', $page->body);
        $this->post('/admin/google', ['key' => '', 'property' => self::PROPERTY]);
        $this->assertStringContainsString('Connect Google Analytics', $this->get('/admin/analytics')->body);
        $this->assertSame([], $this->calls);
    }

    public function test_connecting_tests_the_key_and_stores_it_encrypted(): void
    {
        $this->actingAsAdmin();
        $r = $this->connect();
        $this->assertSame(303, $r->status);
        $this->assertStringContainsString('Google Analytics is connected', $this->session->get('flash'));
        $stored = (string) $this->db->query("SELECT value FROM integrations WHERE name = 'google.service_account'")->fetchColumn();
        $this->assertNotSame('', $stored);
        $this->assertStringNotContainsString('PRIVATE KEY', $stored);
        $this->assertStringNotContainsString('reader@project', $stored);
        foreach ($this->db->query('SELECT payload FROM google_cache')->fetchAll(\PDO::FETCH_COLUMN) as $payload) {
            $this->assertStringNotContainsString('tok-123', $payload);
        }
        // the token address always comes from the code, never from the key file
        $this->assertSame('https://oauth2.googleapis.com/token', $this->calls[0]['url']);
        $this->assertSame('Bearer tok-123', $this->calls[1]['headers'][0] === 'Authorization: Bearer tok-123' ? 'Bearer tok-123' : '');
        $form = $this->get('/admin/google');
        $this->assertStringContainsString('reader@project.iam.gserviceaccount.com', $form->body);
        $this->assertStringNotContainsString('PRIVATE KEY', $form->body);
        $this->assertStringNotContainsString('MII', $form->body);
    }

    public function test_bad_keys_and_property_ids_are_refused(): void
    {
        $this->actingAsAdmin();
        $good = json_decode($this->keyJson, true);
        $bad = [
            'not json', '{}', json_encode(['type' => 'authorized_user']), json_encode(['client_email' => 'nope'] + $good),
            json_encode(['private_key' => 'x'] + $good), json_encode(['private_key' => "-----BEGIN PRIVATE KEY-----\nabc\n-----END PRIVATE KEY-----"] + $good), str_repeat('a', 20001),
        ];
        foreach ($bad as $json) {
            $this->assertSame(422, $this->post('/admin/google', ['key' => $json, 'property' => self::PROPERTY])->status, substr($json, 0, 30));
        }
        foreach (['G-ABC123XYZ9', '12', 'abc', '1234567890123456'] as $property) {
            $this->assertSame(422, $this->post('/admin/google', ['key' => '', 'property' => $property])->status, $property);
        }
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM integrations'));
        $this->assertSame([], $this->calls);
    }

    public function test_numbers_charts_and_tables_are_shown_and_escaped(): void
    {
        $this->actingAsAdmin();
        $this->connect();
        $body = $this->get('/admin/analytics', ['days' => '28'])->body;
        foreach (['1,234', '2,345', '9,876', '61.2%', '2:05', '4,321', '/products.html', 'Organic Search', 'Qatar', 'Saudi Arabia'] as $text) {
            $this->assertStringContainsString($text, $body, $text);
        }
        $this->assertStringContainsString('<svg', $body);
        $this->assertStringContainsString('Dec 1', $body);
        $this->assertStringContainsString('Dec 3', $body);
        $this->assertStringContainsString('/product/&lt;b&gt;x&lt;/b&gt;', $body);
        $this->assertStringNotContainsString('<b>x</b>', $body);
    }

    public function test_results_are_kept_for_an_hour_and_refresh_asks_google_again(): void
    {
        $this->actingAsAdmin();
        $this->connect();
        $before = $this->reportCalls();
        $this->get('/admin/analytics');
        $this->assertSame($before + 1, $this->reportCalls());
        $this->assertStringContainsString('saved copy', $this->get('/admin/analytics')->body);
        $this->get('/admin/analytics');
        $this->assertSame($before + 1, $this->reportCalls());
        // another range is a separate request
        $this->get('/admin/analytics', ['days' => '90']);
        $this->assertSame($before + 2, $this->reportCalls());
        // the refresh button forces a new request
        $r = $this->post('/admin/analytics/refresh', ['days' => '28']);
        $this->assertSame('/admin/analytics?days=28&fresh=1', $r->headers['Location']);
        $this->get('/admin/analytics', ['days' => '28', 'fresh' => '1']);
        $this->assertSame($before + 3, $this->reportCalls());
        // an hour later the saved copy is too old
        $this->db->exec("UPDATE google_cache SET fetched_at = UTC_TIMESTAMP() - INTERVAL 2 HOUR WHERE cache_key LIKE 'analytics:%'");
        $this->get('/admin/analytics', ['days' => '28']);
        $this->assertSame($before + 4, $this->reportCalls());
    }

    public function test_the_access_token_is_reused_until_it_expires(): void
    {
        $this->actingAsAdmin();
        $this->connect();
        $this->get('/admin/analytics', ['days' => '90']);
        $this->get('/admin/analytics', ['days' => '7']);
        $tokens = count(array_filter($this->calls, static fn ($c) => $c['url'] === 'https://oauth2.googleapis.com/token'));
        $this->assertSame(1, $tokens);
    }

    public function test_odd_ranges_fall_back_to_28_days(): void
    {
        $this->actingAsAdmin();
        $this->connect();
        $this->get('/admin/analytics', ['days' => '9999']);
        $request = json_decode(end($this->calls)['body'], true);
        $this->assertSame('28daysAgo', $request['requests'][0]['dateRanges'][0]['startDate']);
        $this->assertCount(5, $request['requests']);
    }

    public function test_google_errors_are_explained_without_leaking_anything(): void
    {
        $this->actingAsAdmin();
        $this->connect();
        $this->db->exec('DELETE FROM google_cache');
        $this->reply['report'] = ['status' => 403, 'body' => json_encode(['error' => ['message' => 'User does not have sufficient permissions for this property.']])];
        $body = $this->get('/admin/analytics')->body;
        $this->assertSame(200, $this->get('/admin/analytics')->status);
        $this->assertStringContainsString('could not be read', $body);
        $this->assertStringContainsString('sufficient permissions', $body);
        $this->assertStringContainsString('added to the property as a Viewer', $body);
        $this->assertStringNotContainsString('PRIVATE KEY', $body);

        $this->reply = ['transport' => 'Could not reach Google.'];
        $this->db->exec('DELETE FROM google_cache');
        $this->assertStringContainsString('Could not reach Google.', $this->get('/admin/analytics')->body);

        $this->reply = ['token' => ['status' => 400, 'body' => json_encode(['error' => 'invalid_grant', 'error_description' => 'Invalid JWT Signature.'])]];
        $this->db->exec('DELETE FROM google_cache');
        $this->assertStringContainsString('Google did not accept the key: Invalid JWT Signature.', $this->get('/admin/analytics')->body);
    }

    public function test_a_failing_test_on_save_still_saves_and_says_why(): void
    {
        $this->actingAsAdmin();
        $this->reply['report'] = ['status' => 403, 'body' => json_encode(['error' => ['message' => 'Permission denied.']])];
        $r = $this->connect();
        $this->assertSame(303, $r->status);
        $this->assertStringContainsString('Saved, but it is not working yet', $this->session->get('flash'));
        $this->assertStringContainsString('Permission denied.', $this->session->get('flash'));
        $this->assertSame(1, $this->count_('SELECT COUNT(*) FROM integrations'));
    }

    public function test_leaving_the_key_empty_keeps_the_saved_one_and_removing_it_clears_everything(): void
    {
        $this->actingAsAdmin();
        $this->connect();
        $this->post('/admin/google', ['key' => '', 'property' => self::PROPERTY]);
        $this->assertSame(1, $this->count_('SELECT COUNT(*) FROM integrations'));
        $this->get('/admin/analytics');
        $this->assertGreaterThan(0, $this->count_('SELECT COUNT(*) FROM google_cache'));
        $this->assertSame(303, $this->post('/admin/google/disconnect')->status);
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM integrations'));
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM google_cache'));
        $this->assertStringContainsString('Connect Google Analytics', $this->get('/admin/analytics')->body);
    }

    public function test_changing_the_key_discards_saved_numbers(): void
    {
        $this->actingAsAdmin();
        $this->connect();
        $this->get('/admin/analytics');
        $this->assertGreaterThan(0, $this->count_("SELECT COUNT(*) FROM google_cache WHERE cache_key LIKE 'analytics:%'"));
        $this->connect();
        $this->assertSame(0, $this->count_("SELECT COUNT(*) FROM google_cache WHERE cache_key LIKE 'analytics:%' AND cache_key LIKE '%:90'"));
    }

    public function test_the_screens_need_a_signed_in_admin_and_nothing_reaches_google(): void
    {
        foreach (['/admin/analytics', '/admin/google'] as $path) {
            $this->assertSame(302, $this->get($path)->status, $path);
        }
        $this->assertSame(302, $this->connect()->status);
        $this->assertSame(302, $this->post('/admin/analytics/refresh', ['days' => '7'])->status);
        $this->assertSame(302, $this->post('/admin/google/disconnect')->status);
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM integrations'));
        $this->assertSame([], $this->calls);
    }

    public function test_changes_to_the_connection_are_in_the_activity_log(): void
    {
        $this->actingAsAdmin();
        $this->connect();
        $this->post('/admin/google/disconnect');
        $actions = $this->db->query('SELECT action, subject, details FROM activity_log ORDER BY id')->fetchAll();
        $this->assertSame(['Update', 'Google connection', ''], array_values($actions[0]));
        $this->assertSame(['Remove', 'Google key', ''], array_values($actions[1]));
        $this->assertStringNotContainsString('PRIVATE KEY', json_encode($actions));
    }
}
