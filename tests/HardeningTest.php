<?php
namespace Oslo\Tests;

use Oslo\Config;
use Oslo\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;

final class HardeningTest extends TestCase
{
    private function good(): array
    {
        return ['db' => ['dsn' => 'mysql:host=x;dbname=y', 'user' => 'u', 'password' => 'p'],
            'app' => ['url' => 'https://example.test', 'storage' => $this->tmp . '/storage', 'public' => $this->tmp . '/public', 'key' => str_repeat('a', 40), 'setup_token' => ''],
            'mail' => ['driver' => 'file']];
    }

    public function test_a_complete_config_has_no_problems(): void
    {
        $this->assertSame([], Config::fromArray($this->good())->problems());
    }

    public static function broken(): array
    {
        return [
            'no key' => ['app', 'key', ''], 'short key' => ['app', 'key', 'short'], 'no url' => ['app', 'url', ''], 'url with slash' => ['app', 'url', 'https://x.test/'],
            'no database' => ['db', 'dsn', ''], 'storage missing' => ['app', 'storage', '/nonexistent/x'], 'public missing' => ['app', 'public', '/nonexistent/y'],
            'unknown mail driver' => ['mail', 'driver', 'pigeon'], 'smtp without host' => ['mail', 'driver', 'smtp'], 'short setup token' => ['app', 'setup_token', 'abc'],
        ];
    }

    #[DataProvider('broken')]
    public function test_a_broken_config_is_reported(string $group, string $key, string $value): void
    {
        $config = $this->good();
        $config[$group][$key] = $value;
        $this->assertNotSame([], Config::fromArray($config)->problems());
    }

    public function test_storage_inside_the_web_root_is_refused(): void
    {
        $config = $this->good();
        mkdir($this->tmp . '/public/storage');
        $config['app']['storage'] = $this->tmp . '/public/storage';
        $this->assertNotSame([], Config::fromArray($config)->problems());
    }

    public function test_the_front_controller_shows_a_plain_503_and_logs_why(): void
    {
        $config = $this->tmp . '/bad-config.php';
        file_put_contents($config, "<?php return ['app' => ['key' => 'x-secret-value']];");
        $out = (string) shell_exec('OSLO_CONFIG=' . escapeshellarg($config) . ' ' . PHP_BINARY . ' -d error_log=' . escapeshellarg($this->tmp . '/boot.log') . ' ' . escapeshellarg(__DIR__ . '/../public/index.php') . ' 2>&1');
        $this->assertStringContainsString('temporarily unavailable', $out);
        $this->assertStringNotContainsString('x-secret-value', $out . @file_get_contents($this->tmp . '/boot.log'));
        $this->assertStringContainsString('app.url', (string) file_get_contents($this->tmp . '/boot.log'));
    }

    public function test_security_headers(): void
    {
        $h = $this->get('/')->headers;
        $this->assertStringContainsString("script-src 'self';", $h['Content-Security-Policy']);
        $this->assertStringContainsString("frame-ancestors 'none'", $h['Content-Security-Policy']);
        $this->assertSame('max-age=31536000', $h['Strict-Transport-Security']);
        $app = new \Oslo\Http\App(Config::fromArray(['app' => ['url' => 'http://localhost:1', 'storage' => $this->tmp . '/storage']] ), $this->db, $this->session);
        $this->assertArrayNotHasKey('Strict-Transport-Security', $app->handle(new Request('GET', '/nope'))->headers);
    }

    public function test_no_template_has_inline_script_or_event_handlers(): void
    {
        foreach (glob(__DIR__ . '/../templates/{,*/}*.php', GLOB_BRACE) as $file) {
            $s = file_get_contents($file);
            // JSON data blocks (structured data, integration IDs) are data, not code: the content security policy does not run them
            $this->assertDoesNotMatchRegularExpression('#<script(?![^>]*\bsrc=)(?![^>]*type="application/(?:ld\+)?json")[^>]*>#', $s, $file);
            $this->assertDoesNotMatchRegularExpression('#<[a-z][^>]*\son[a-z]+="#i', $s, $file);
        }
    }

    public function test_log_is_rotated_when_large(): void
    {
        $log = $this->tmp . '/storage/logs/app.log';
        file_put_contents($log, str_repeat('x', 5 * 1024 * 1024 + 1));
        $this->app->log(new \RuntimeException('after-rotation'));
        $this->assertFileExists("$log.1");
        $this->assertStringContainsString('after-rotation', file_get_contents($log));
        $this->assertLessThan(2000, filesize($log));
    }

    public function test_oversize_message_names_the_right_limit(): void
    {
        $big = fn (string $path) => $this->app->handle(new Request('POST', $path, server: ['CONTENT_LENGTH' => '99000000']))->body;
        $this->assertStringContainsString('20 MB', $big('/api/quote'));
        $this->assertStringContainsString('8 MB', $big('/admin/products/new'));
    }

    public function test_quote_form_cannot_be_submitted_without_javascript(): void
    {
        $body = $this->get('/request-for-quote.html')->body;
        $this->assertStringNotContainsString('action="/api/quote"', $body);
        $this->assertMatchesRegularExpression('#<button[^>]*type="submit"[^>]*disabled#', $body);
    }

    public function test_apache_files_do_not_depend_on_options_overrides(): void
    {
        foreach (['public/.htaccess', 'public/uploads/.htaccess'] as $file) {
            $this->assertDoesNotMatchRegularExpression('/^\s*Options\b/m', file_get_contents(__DIR__ . "/../$file"), $file);
        }
    }

    public function test_apache_never_serves_dot_files(): void
    {
        $this->assertMatchesRegularExpression('/<FilesMatch "\^\\\.">\s+Require all denied\s+<\/FilesMatch>/', file_get_contents(__DIR__ . '/../public/.htaccess'));
    }
}
