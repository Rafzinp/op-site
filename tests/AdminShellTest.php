<?php
namespace Oslo\Tests;

final class AdminShellTest extends TestCase
{
    public function test_the_sidebar_has_groups_icons_and_a_view_site_link(): void
    {
        $this->actingAsAdmin();
        $body = $this->get('/admin')->body;
        foreach (['Overview', 'Content', 'Inbox &amp; media', 'Appearance', 'SEO &amp; insights', 'Administration'] as $group) {
            $this->assertStringContainsString('<p class="group">' . $group . '</p>', $body, $group);
        }
        $this->assertStringContainsString('<span class="badge">Admin</span>', $body);
        $this->assertStringContainsString('class="side-foot" href="/" target="_blank" rel="noopener"', $body);
        $this->assertStringContainsString('<svg class="ic"', $body);
        $this->assertStringContainsString('data-theme-toggle', $body);
        $this->assertStringContainsString('<script src="/assets/js/admin-theme.js"></script>', $body);
        $this->assertStringContainsString('Administrator</small>', $body);
    }

    public function test_the_current_menu_item_is_marked_even_on_sub_pages(): void
    {
        $this->actingAsAdmin();
        $this->makeProduct('Hot cup lids');
        $current = static function (string $html): array {
            preg_match_all('#<a href="([^"]+)" aria-current="page">#', $html, $m);
            return $m[1];
        };
        $this->assertSame(['/admin'], $current($this->get('/admin')->body));
        $this->assertSame(['/admin/products'], $current($this->get('/admin/products')->body));
        $id = $this->count_('SELECT id FROM products');
        $this->assertSame(['/admin/products'], $current($this->get("/admin/products/$id")->body));
        $this->assertSame(['/admin/seo'], $current($this->get('/admin/seo/edit', ['path' => '/about.html'])->body));
        $this->assertSame(['/admin/pages'], $current($this->get('/admin/pages')->body));
    }

    public function test_the_dashboard_shows_counts_the_chart_and_recent_activity(): void
    {
        $this->actingAsAdmin();
        $this->makeProduct('One');
        $this->makeProduct('Two');
        $this->db->exec("INSERT INTO contact_messages (submission_key, name, email, topic, message, created_at) VALUES ('k1', 'A', 'a@example.test', 'General', 'Hello there', UTC_TIMESTAMP())");
        $this->db->exec("INSERT INTO activity_log (admin_name, action, subject, details, created_at) VALUES ('Rafzin', 'Update', 'product', 'Two', UTC_TIMESTAMP() - INTERVAL 5 MINUTE)");
        $body = $this->get('/admin')->body;
        $this->assertStringContainsString('<b>2</b>Products', $body);
        $this->assertStringContainsString('Enquiries, last 14 days', $body);
        $this->assertStringContainsString('Total in the last 14 days: 1', $body);
        $this->assertStringContainsString('<strong>Rafzin</strong> update product · Two', $body);
        $this->assertStringContainsString('5 min ago', $body);
        $this->assertStringContainsString('/admin/products/new', $body);
        $this->assertStringContainsString('/admin/redirects/new', $body);
    }

    public function test_the_pages_screen_scores_each_page_and_links_to_the_editors(): void
    {
        $this->actingAsAdmin();
        $body = $this->get('/admin/pages')->body;
        $this->assertStringContainsString('<strong>Home</strong>', $body);
        $this->assertStringContainsString('/admin/seo/edit?path=%2Fabout.html', $body);
        $this->assertStringContainsString('/admin/schema/edit?path=%2Fabout.html', $body);
        $this->assertStringContainsString('Hidden from Google', $body);
        $this->assertMatchesRegularExpression('#<span class="pill[^"]*">\d/5</span>#', $body);
        // a good title and description raise the score
        $before = preg_match('#About us.*?<span class="pill[^"]*">(\d)/5#s', $body, $m) ? (int) $m[1] : -1;
        $this->post('/admin/seo/edit', ['path' => '/about.html', 'title' => 'About Oslopack, packaging supplier in Doha', 'description' => str_repeat('Packaging for Qatar kitchens. ', 4)]);
        preg_match('#About us.*?<span class="pill[^"]*">(\d)/5#s', $this->get('/admin/pages')->body, $after);
        $this->assertGreaterThan($before, (int) $after[1]);
    }

    public function test_the_seo_editor_shows_a_readiness_checklist_with_counters(): void
    {
        $this->actingAsAdmin();
        $body = $this->get('/admin/seo/edit', ['path' => '/about.html'])->body;
        $this->assertStringContainsString('Search readiness', $body);
        $this->assertStringContainsString('Search title 30 to 60 characters', $body);
        $this->assertStringContainsString('Mentions Qatar or Doha', $body);
        $this->assertStringContainsString('data-count-for="title"', $body);
        $this->assertStringContainsString('data-count-for="description"', $body);
    }

    public function test_readiness_checks(): void
    {
        $good = \Oslo\Site\Seo::checks('Paper cups in Doha | wholesale from oslopack', str_repeat('Wholesale cups for Qatar cafés. ', 4), true, true);
        $this->assertSame([true, true, true, true, true], array_column($good, 1));
        $bad = \Oslo\Site\Seo::checks('Hi', 'Short', false, false);
        $this->assertSame([false, false, false, false, false], array_column($bad, 1));
        $extra = \Oslo\Site\Seo::checks('Hi', 'Short', true, true, [['Has a brand', true]]);
        $this->assertCount(6, $extra);
    }

    public function test_the_screens_need_a_signed_in_admin_and_signed_out_pages_use_the_plain_layout(): void
    {
        $this->assertSame(302, $this->get('/admin/pages')->status);
        $login = $this->get('/admin/login')->body;
        $this->assertStringNotContainsString('class="side"', $login);
        $this->assertStringContainsString('class="narrow"', $login);
    }

    public function test_time_ago(): void
    {
        $now = strtotime('2026-12-01 12:00:00 UTC');
        $this->assertSame('just now', time_ago('2026-12-01 11:59:30', $now));
        $this->assertSame('5 min ago', time_ago('2026-12-01 11:55:00', $now));
        $this->assertSame('3 h ago', time_ago('2026-12-01 09:00:00', $now));
        $this->assertSame('2 d ago', time_ago('2026-11-29 12:00:00', $now));
    }

    public function test_the_theme_and_menu_scripts_exist_and_pass_the_csp(): void
    {
        $this->assertFileExists(__DIR__ . '/../public/assets/js/admin-theme.js');
        $this->assertStringContainsString('data-theme-toggle', file_get_contents(__DIR__ . '/../public/assets/js/admin.js'));
        $this->actingAsAdmin();
        $this->assertStringContainsString("script-src 'self';", $this->get('/admin')->headers['Content-Security-Policy']);
    }
}
