<?php
namespace Oslo\Tests;

use Oslo\Data\Migrator;
use Oslo\Http\Response;

final class FoundationTest extends TestCase
{
    public function test_unknown_path_is_404_with_plain_message(): void
    {
        $r = $this->get('/nope');
        $this->assertSame(404, $r->status);
        $this->assertStringContainsString('Page not found', $r->body);
        $this->assertStringNotContainsString('Stack trace', $r->body);
    }

    public function test_migrations_run_once(): void
    {
        $this->assertSame([], Migrator::run($this->db, __DIR__ . '/../database/migrations'));
    }

    public function test_escape(): void
    {
        $this->assertSame('&lt;a b=&quot;1&quot;&gt;&#039;', e('<a b="1">\''));
    }

    public function test_handler_exception_is_500_and_logged_not_shown(): void
    {
        $this->app->router->get('/boom', static fn (): Response => throw new \RuntimeException('secret-detail'));
        $r = $this->get('/boom');
        $this->assertSame(500, $r->status);
        $this->assertStringNotContainsString('secret-detail', $r->body);
        $this->assertStringContainsString('secret-detail', file_get_contents($this->tmp . '/storage/logs/app.log'));
    }

    public function test_route_parameters_are_passed(): void
    {
        $this->app->router->get('/x/{slug}', static fn ($app, $req, array $p): Response => Response::html($p['slug']));
        $this->assertSame('abc-1', $this->get('/x/abc-1')->body);
        $this->assertSame(404, $this->get('/x/a/b')->status);
    }

    public function test_every_response_has_security_headers(): void
    {
        $h = $this->get('/nope')->headers;
        $this->assertSame('nosniff', $h['X-Content-Type-Options']);
        $this->assertSame('DENY', $h['X-Frame-Options']);
    }
}
