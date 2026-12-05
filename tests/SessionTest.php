<?php
namespace Oslo\Tests;

use Oslo\Data\Admins;
use Oslo\Security\AdminAuth;
use PHPUnit\Framework\Attributes\DataProvider;

final class SessionTest extends TestCase
{
    private int $now = 1_800_000_000;
    private array $me;

    private function signIn(): void
    {
        $this->app->clock = fn (): int => $this->now;
        $this->me = $this->actingAsAdmin();
    }

    private function signedIn(): bool
    {
        return $this->get('/admin/users')->status === 200;
    }

    public function test_admin_is_signed_out_after_60_minutes_idle(): void
    {
        $this->signIn();
        $this->now += 3599;
        $this->assertTrue($this->signedIn());
        $this->now += 3599;
        $this->assertTrue($this->signedIn(), 'activity restarts the idle clock');
        $this->now += 3601;
        $this->assertFalse($this->signedIn());
        $this->assertStringContainsString('signed out after being inactive', $this->get('/admin/login')->body);
    }

    public function test_admin_is_signed_out_after_12_hours_even_when_active(): void
    {
        $this->signIn();
        for ($i = 0; $i < 14; $i++) {
            $this->now += 3000;
            $this->assertTrue($this->signedIn(), "request $i");
        }
        $this->now += 1300;
        $this->assertFalse($this->signedIn());
    }

    public function test_a_form_sent_after_the_timeout_goes_to_sign_in_and_changes_nothing(): void
    {
        $this->signIn();
        $this->now += 4000;
        $r = $this->post('/admin/users/invite', ['name' => 'Late', 'email' => 'late@example.test']);
        $this->assertSame('/admin/login', $r->headers['Location']);
        $this->assertSame(1, $this->count_('SELECT COUNT(*) FROM admin_users'));
    }

    public function test_an_admin_form_with_a_vanished_session_goes_to_sign_in(): void
    {
        $r = $this->post('/admin/users/invite', ['name' => 'X', 'email' => 'x@example.test', '_csrf' => 'stale'], [], csrf: false);
        $this->assertSame([303, '/admin/login'], [$r->status, $r->headers['Location']]);
    }

    public static function enders(): array
    {
        return ['password changed' => ['setPassword', 'another-long-password'], 'disabled then enabled' => ['toggle', null], 'sign out everywhere' => ['bumpVersion', null]];
    }

    #[DataProvider('enders')]
    public function test_account_changes_end_existing_sessions(string $change, ?string $value): void
    {
        $this->signIn();
        $admins = new Admins($this->db);
        match ($change) {
            'setPassword' => $admins->setPassword($this->me['id'], $value),
            'toggle' => [$admins->setActive($this->me['id'], false), $admins->setActive($this->me['id'], true)],
            'bumpVersion' => $admins->bumpVersion($this->me['id']),
        };
        $this->assertFalse($this->signedIn());
    }

    public function test_a_session_holding_only_an_id_is_not_signed_in(): void
    {
        $this->session->set('admin_id', $this->makeAdmin());
        $this->assertFalse($this->signedIn());
    }

    public function test_sign_out_other_devices_keeps_this_one(): void
    {
        $this->signIn();
        $other = new \Oslo\Security\ArraySession();
        $otherApp = new \Oslo\Http\App($this->config, $this->db, $other);
        (new AdminAuth($otherApp))->establish((new Admins($this->db))->find($this->me['id']));
        $this->assertSame(303, $this->post('/admin/account/signout-others', ['current' => self::PASSWORD])->status);
        $this->assertTrue($this->signedIn());
        $this->assertNull((new AdminAuth($otherApp))->user());
    }

    public function test_changing_my_password_needs_the_current_one(): void
    {
        $this->signIn();
        $url = '/admin/account/password';
        $this->assertSame(200, $this->get('/admin/account')->status);
        $this->assertSame(422, $this->post($url, ['current' => 'wrong-password-123', 'password' => 'a-new-long-password'])->status);
        $this->assertSame(422, $this->post($url, ['current' => self::PASSWORD, 'password' => 'short'])->status);
        $this->assertSame(303, $this->post($url, ['current' => self::PASSWORD, 'password' => 'a-new-long-password'])->status);
        $this->assertTrue($this->signedIn(), 'the device that changed it stays signed in');
        $this->assertTrue(password_verify('a-new-long-password', (new Admins($this->db))->find($this->me['id'])['password_hash']));
    }

    public function test_current_password_guesses_are_limited(): void
    {
        $this->signIn();
        for ($i = 0; $i < 5; $i++) {
            $this->post('/admin/account/password', ['current' => 'nope-nope-nope', 'password' => 'a-new-long-password']);
        }
        $this->assertSame(422, $this->post('/admin/account/password', ['current' => self::PASSWORD, 'password' => 'a-new-long-password'])->status);
    }

    public function test_sign_out_destroys_the_session(): void
    {
        $this->signIn();
        $this->post('/admin/logout');
        $this->assertTrue($this->session->destroyed);
        $this->assertFalse($this->signedIn());
    }

    public function test_browsing_creates_no_session(): void
    {
        $this->makeProduct('Cup');
        foreach (['/', '/about.html', '/products.html', '/product/cup', '/search.html', '/request-for-quote.html', '/wishlist.html', '/missing'] as $path) {
            $this->get($path);
        }
        $this->get('/api/products', ['slugs' => 'cup']);
        $this->post('/api/quote', [], [], csrf: false);
        $this->assertFalse($this->session->started);
        $this->get('/api/token');
        $this->assertTrue($this->session->started);
    }

    private function native(string $code): string
    {
        $dir = $this->tmp . '/storage/sessions';
        $boot = 'require ' . var_export(dirname(__DIR__) . '/vendor/autoload.php', true) . ';'
            . '$s = new Oslo\Security\NativeSession(true, ' . var_export($dir, true) . ');';
        return (string) shell_exec(PHP_BINARY . ' -r ' . escapeshellarg($boot . $code));
    }

    public function test_real_sessions_do_not_start_on_reads_without_a_cookie(): void
    {
        $this->assertSame('none', $this->native('$s->get("x"); echo session_status() === PHP_SESSION_NONE ? "none" : "started";'));
    }

    public function test_real_cookie_is_host_locked_and_strict(): void
    {
        $out = $this->native('$s->set("x", 1); $p = session_get_cookie_params(); echo session_name(), "|", (int) $p["secure"], (int) $p["httponly"], "|", $p["samesite"], "|", $p["path"], "|", $p["domain"], "|", ini_get("session.use_strict_mode"), ini_get("session.use_only_cookies");');
        $this->assertSame('__Host-oslo|11|Lax|/||11', $out);
    }

    public static function rotations(): array
    {
        return ['sign out other devices' => ['/admin/account/signout-others', []], 'password change' => ['/admin/account/password', ['password' => 'a-new-long-password']]];
    }

    /** Neither action may restart the 12-hour limit, or a session could be kept alive for ever. */
    #[DataProvider('rotations')]
    public function test_account_actions_do_not_restart_the_12_hour_limit(string $url, array $extra): void
    {
        $this->signIn();
        for ($i = 0; $i < 13; $i++) {
            $this->now += 3000;
            $this->assertTrue($this->signedIn());
        }
        $this->assertSame(303, $this->post($url, $extra + ['current' => self::PASSWORD])->status);
        $this->now += 3000;   // 14 x 50 minutes is within 12 hours
        $this->assertTrue($this->signedIn());
        $this->now += 1300;   // now past 12 hours since signing in
        $this->assertFalse($this->signedIn());
    }

    public function test_signing_out_other_devices_needs_the_current_password(): void
    {
        $this->signIn();
        $other = new \Oslo\Security\ArraySession();
        $otherApp = new \Oslo\Http\App($this->config, $this->db, $other);
        $otherApp->clock = $this->app->clock;
        (new AdminAuth($otherApp))->establish((new Admins($this->db))->find($this->me['id']));
        foreach ([[], ['current' => 'wrong-password-123']] as $data) {
            $this->assertSame(422, $this->post('/admin/account/signout-others', $data)->status);
        }
        $this->assertNotNull((new AdminAuth($otherApp))->user());
    }
}
