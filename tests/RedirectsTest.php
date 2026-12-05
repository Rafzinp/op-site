<?php
namespace Oslo\Tests;

final class RedirectsTest extends TestCase
{
    private function add(string $from, string $to, int $code = 301)
    {
        return $this->post('/admin/redirects/new', ['from' => $from, 'to' => $to, 'code' => (string) $code]);
    }

    public function test_added_redirect_sends_visitors_and_counts_uses(): void
    {
        $this->actingAsAdmin();
        $this->assertSame(303, $this->add('/old-page/', '/products.html')->status);
        foreach (['/old-page', '/old-page/'] as $path) {
            $r = $this->get($path, ['utm_source' => 'x']);
            $this->assertSame(301, $r->status, $path);
            $this->assertSame('/products.html', $r->headers['Location']);
        }
        $this->assertSame(2, $this->count_('SELECT hits FROM redirects'));
        $this->assertSame(302, ($this->add('/temp', 'https://example.org/x', 302))->status === 303 ? $this->get('/temp')->status : 0);
        $this->assertSame('https://example.org/x', $this->get('/temp')->headers['Location']);
    }

    public function test_a_redirect_wins_over_an_existing_page(): void
    {
        $this->actingAsAdmin();
        $this->add('/about.html', '/contact.html');
        $this->assertSame('/contact.html', $this->get('/about.html')->headers['Location']);
    }

    public function test_bad_input_is_refused(): void
    {
        $this->actingAsAdmin();
        $bad = [
            ['old', '/x'], ['/', '/x'], ['//evil.test', '/x'], ['/a?b=1', '/x'], ['/admin/users', '/x'], ['/admin', '/x'],
            ['/a', 'javascript:alert(1)'], ['/a', '//evil.test'], ['/a', 'http://insecure.test'], ['/a', '/a'], ['/a', '/a/'],
        ];
        foreach ($bad as [$from, $to]) {
            $this->assertSame(422, $this->add($from, $to)->status, "$from -> $to");
        }
        $this->assertSame(422, $this->add('/a', '/b', 999)->status);
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM redirects'));
    }

    public function test_duplicates_and_circles_are_refused(): void
    {
        $this->actingAsAdmin();
        $this->assertSame(303, $this->add('/a', '/b')->status);
        $this->assertSame(422, $this->add('/a', '/c')->status);
        $this->assertSame(422, $this->add('/b', '/a')->status);
        $this->assertSame(1, $this->count_('SELECT COUNT(*) FROM redirects'));
    }

    public function test_removing_a_redirect_stops_it(): void
    {
        $this->actingAsAdmin();
        $this->add('/old', '/products.html');
        $id = $this->count_('SELECT id FROM redirects');
        $this->assertSame(303, $this->post("/admin/redirects/$id/delete")->status);
        $this->assertSame(404, $this->get('/old')->status);
    }

    public function test_missing_addresses_are_logged_and_can_be_redirected_or_ignored(): void
    {
        $this->actingAsAdmin();
        $this->get('/gone-page');
        $this->get('/gone-page/');
        $this->get('/other-gone');
        $this->assertSame(2, $this->count_("SELECT hits FROM not_found WHERE path = '/gone-page'"));
        $list = $this->get('/admin/redirects', ['tab' => '404']);
        $this->assertStringContainsString('/gone-page', $list->body);
        $this->assertStringContainsString('/admin/redirects/new?from=%2Fgone-page', $list->body);

        $this->assertStringContainsString('value="/gone-page"', $this->get('/admin/redirects/new', ['from' => '/gone-page'])->body);
        $this->add('/gone-page', '/products.html');
        $this->assertSame(0, $this->count_("SELECT COUNT(*) FROM not_found WHERE path = '/gone-page'"));

        $this->post('/admin/redirects/404/dismiss', ['path' => '/other-gone']);
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM not_found'));
    }

    public function test_only_page_requests_are_logged_and_the_log_has_a_size_limit(): void
    {
        $this->get('/admin/nothing');
        $this->post('/nothing', []);
        $this->get('/' . str_repeat('a', 300));
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM not_found'));

        $rows = [];
        for ($i = 0; $i < 2000; $i++) {
            $rows[] = "('/seed-$i')";
        }
        $this->db->exec('INSERT INTO not_found (path) VALUES ' . implode(',', $rows));
        $this->get('/one-too-many');
        $this->assertSame(2000, $this->count_('SELECT COUNT(*) FROM not_found'));
        $this->get('/seed-5');
        $this->assertSame(2, $this->count_("SELECT hits FROM not_found WHERE path = '/seed-5'"));
    }

    public function test_redirect_screens_need_a_signed_in_admin(): void
    {
        $this->assertSame(302, $this->get('/admin/redirects')->status);
        $this->assertSame(302, $this->get('/admin/redirects/new')->status);
        $this->assertSame(302, $this->post('/admin/redirects/new', ['from' => '/a', 'to' => '/b', 'code' => '301'])->status);
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM redirects'));
    }
}
