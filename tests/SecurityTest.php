<?php
namespace Oslo\Tests;

use DateTimeImmutable;
use Oslo\Http\Request;
use Oslo\Http\Response;
use Oslo\Security\RateLimiter;
use Oslo\Security\Tokens;

final class SecurityTest extends TestCase
{
    public function test_post_without_csrf_is_419(): void
    {
        $this->app->router->post('/x', static fn (): Response => Response::html('done'));
        $this->assertSame(419, $this->post('/x', [], [], csrf: false)->status);
        $this->assertSame('done', $this->post('/x')->body);
    }

    public function test_csrf_header_is_accepted(): void
    {
        $this->app->router->post('/x', static fn (): Response => Response::html('done'));
        $token = \Oslo\Security\Csrf::token($this->session);
        $r = $this->app->handle(new Request('POST', '/x', server: ['HTTP_X_CSRF_TOKEN' => $token]));
        $this->assertSame(200, $r->status);
    }

    public function test_oversized_post_says_file_too_large(): void
    {
        $r = $this->app->handle(new Request('POST', '/api/quote', server: ['CONTENT_LENGTH' => '99000000']));
        $this->assertSame(413, $r->status);
        $this->assertStringContainsString('too large', $r->body);
    }

    public function test_token_is_single_use_expires_and_is_stored_hashed(): void
    {
        $tokens = new Tokens($this->db);
        $now = new DateTimeImmutable('2026-12-01 10:00:00 UTC');
        $raw = $tokens->issue('reset', 7, 60, $now);
        $this->assertSame(0, (int) $this->db->query("SELECT COUNT(*) FROM tokens WHERE token_hash = " . $this->db->quote($raw))->fetchColumn());
        $this->assertNull($tokens->consume('invite', $raw, $now), 'wrong purpose');
        $this->assertSame(7, $tokens->peek('reset', $raw, $now));
        $this->assertSame(7, $tokens->consume('reset', $raw, $now));
        $this->assertNull($tokens->consume('reset', $raw, $now));
        $expired = $tokens->issue('reset', 7, 60, $now);
        $this->assertNull($tokens->consume('reset', $expired, $now->modify('+61 seconds')));
    }

    public function test_sixth_hit_in_window_is_refused_then_allowed_later(): void
    {
        $limiter = new RateLimiter($this->db);
        $now = new DateTimeImmutable('2026-12-01 10:00:00 UTC');
        for ($i = 0; $i < 5; $i++) {
            $this->assertTrue($limiter->hit('form', 'ip', 5, 600, $now));
        }
        $this->assertFalse($limiter->hit('form', 'ip', 5, 600, $now));
        $this->assertTrue($limiter->hit('form', 'other-ip', 5, 600, $now));
        $this->assertTrue($limiter->hit('form', 'ip', 5, 600, $now->modify('+601 seconds')));
    }
}
