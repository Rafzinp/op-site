<?php
namespace Oslo\Tests;

final class ProductionReviewTest extends TestCase
{
    public function test_a_misplaced_app_folder_shows_the_plain_page_without_server_paths(): void
    {
        $web = $this->tmp . '/deploy/public_html';
        mkdir($web, 0700, true);
        copy(__DIR__ . '/../public/index.php', "$web/index.php");   // oslopack-app is missing
        $out = (string) shell_exec(PHP_BINARY . ' -d display_errors=1 -d error_log=' . escapeshellarg($this->tmp . '/boot.log') . ' ' . escapeshellarg("$web/index.php") . ' 2>/dev/null');
        $this->assertStringContainsString('temporarily unavailable', $out);
        $this->assertStringNotContainsString($this->tmp, $out);
        $this->assertStringNotContainsString('Fatal', $out);
        $this->assertStringContainsString('oslopack-app', (string) file_get_contents($this->tmp . '/boot.log'));
    }

    public function test_an_admin_form_sent_after_the_idle_limit_says_nothing_was_saved(): void
    {
        $now = 1_800_000_000;
        $this->app->clock = function () use (&$now): int { return $now; };
        $this->actingAsAdmin();
        $now += 4000;
        $this->assertSame('/admin/login', $this->post('/admin/users/invite', ['name' => 'Late', 'email' => 'late@example.test'])->headers['Location']);
        $this->assertStringContainsString('nothing was changed', $this->get('/admin/login')->body);
    }

    private function localServer(string $command, string $dir): string
    {
        return (string) shell_exec('OSLO_LOCAL_DIR=' . escapeshellarg($dir) . ' ' . escapeshellarg(__DIR__ . '/../bin/local-server') . " $command 2>&1");
    }

    public function test_a_stale_pid_file_never_stops_someone_elses_process(): void
    {
        $dir = $this->tmp . '/local';
        mkdir("$dir/run", 0700, true);
        $other = proc_open(['/bin/sleep', '30'], [], $pipes);
        $pid = proc_get_status($other)['pid'];
        file_put_contents("$dir/run/httpd.pid", (string) $pid);
        try {
            $this->assertStringContainsString('httpd stopped', $this->localServer('status', $dir));
            $this->localServer('stop', $dir);
            usleep(300_000);
            $this->assertTrue(proc_get_status($other)['running'], 'an unrelated process was killed');
            $this->assertFileDoesNotExist("$dir/run/httpd.pid");
        } finally {
            proc_terminate($other);
            proc_close($other);
        }
    }

    public function test_the_guide_protects_lines_the_host_added_to_htaccess(): void
    {
        $guide = file_get_contents(__DIR__ . '/../docs/DEPLOY.md');
        $this->assertStringContainsString('Keep any lines your host added', $guide);
        $htaccess = file_get_contents(__DIR__ . '/../public/.htaccess');
        $this->assertStringContainsString('# BEGIN oslopack', $htaccess);
        $this->assertStringContainsString('# END oslopack', $htaccess);
    }
}
