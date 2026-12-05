<?php
namespace Oslo\Tests;

use Oslo\Data\SocialLinks;

final class SocialLinksTest extends TestCase
{
    private function add(array $over = [], array $files = [])
    {
        return $this->post('/admin/social/new', $over + ['platform' => 'youtube', 'label' => '', 'url' => 'https://www.youtube.com/@oslopack', 'in_header' => '1', 'in_footer' => '1', 'enabled' => '1'], $files);
    }

    private function id(string $label): int
    {
        return $this->count_('SELECT id FROM social_links WHERE label = ?', [$label]);
    }

    private function part(string $html, string $from, string $to): string
    {
        $start = strpos($html, $from);
        return substr($html, $start, strpos($html, $to, $start) - $start);
    }

    public function test_a_new_link_shows_in_the_header_the_footer_and_the_organization_data(): void
    {
        $this->actingAsAdmin();
        $this->assertSame(303, $this->add()->status);
        $home = $this->get('/')->body;
        foreach (['<div class="hd-top">' => '</div>', '<div class="hd-foot">' => '</div>', '<div class="yk-fb">' => '<div class="yk-wm"'] as $from => $to) {
            $part = $this->part($home, $from, $to);
            $this->assertStringContainsString('<a href="https://www.youtube.com/@oslopack" rel="noopener" target="_blank" aria-label="YouTube" title="YouTube"><svg', $part, $from);
        }
        $this->assertStringContainsString('"sameAs":["https://www.youtube.com/@oslopack"]', $home);
    }

    public function test_placement_and_the_on_off_switch_are_obeyed(): void
    {
        $this->actingAsAdmin();
        $this->add(['in_header' => '0']);
        $home = $this->get('/')->body;
        $this->assertStringNotContainsString('youtube.com', $this->part($home, '<div class="hd-top">', '</header>'));
        $this->assertStringContainsString('youtube.com', $this->part($home, '<div class="yk-fb">', '<div class="yk-wm"'));
        $this->assertSame(303, $this->post('/admin/social/' . $this->id('YouTube') . '/toggle')->status);
        $this->assertStringNotContainsString('youtube.com', $this->get('/')->body);
    }

    public function test_links_can_be_edited_reordered_and_deleted(): void
    {
        $this->actingAsAdmin();
        $this->add();
        $this->add(['platform' => 'x', 'url' => 'https://x.com/oslopack']);
        $this->assertSame(['YouTube', 'X'], array_column((new SocialLinks($this->db))->all(), 'label'));
        $this->post('/admin/social/' . $this->id('X') . '/up');
        $this->assertSame(['X', 'YouTube'], array_column((new SocialLinks($this->db))->all(), 'label'));
        $this->assertSame(303, $this->post('/admin/social/' . $this->id('X'), ['platform' => 'x', 'label' => 'Our X', 'url' => 'https://x.com/oslo', 'in_footer' => '1', 'enabled' => '1'])->status);
        $this->assertStringContainsString('<a href="https://x.com/oslo" rel="noopener" target="_blank" aria-label="Our X"', $this->get('/')->body);
        $this->assertSame(303, $this->post('/admin/social/' . $this->id('Our X') . '/delete')->status);
        $this->assertSame(['YouTube'], array_column((new SocialLinks($this->db))->all(), 'label'));
        $this->assertSame(200, $this->get('/admin/social')->status);
        $this->assertSame(200, $this->get('/admin/social/' . $this->id('YouTube'))->status);
        $this->assertSame(404, $this->get('/admin/social/999999')->status);
    }

    public function test_a_custom_link_needs_a_name_and_can_carry_its_own_icon(): void
    {
        $this->actingAsAdmin();
        $this->assertSame(422, $this->add(['platform' => 'custom', 'url' => 'https://example.com/me'])->status);
        $this->assertSame(303, $this->add(['platform' => 'custom', 'label' => 'Talk "to" <us>', 'url' => 'https://example.com/me'], ['icon' => $this->upload('i.png', $this->png())])->status);
        $home = $this->get('/')->body;
        $this->assertMatchesRegularExpression('#aria-label="Talk &quot;to&quot; &lt;us&gt;" title="[^"]+"><img src="/uploads/social/[a-f0-9]{32}\.webp" alt="" width="20" height="20">#', $home);
        $this->assertSame(422, $this->add(['platform' => 'custom', 'label' => 'Bad', 'url' => 'https://example.com'], ['icon' => $this->upload('i.svg', '<svg onload=alert(1)>')])->status);
    }

    public function test_only_safe_addresses_and_known_platforms_are_accepted(): void
    {
        $this->actingAsAdmin();
        foreach (['', 'http://insecure.test', 'javascript:alert(1)', 'https://x.test/"><script>', '/about.html', 'https://' . str_repeat('a', 300)] as $url) {
            $this->assertSame(422, $this->add(['url' => $url])->status, $url);
        }
        $this->assertSame(422, $this->add(['platform' => 'myspace'])->status);
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM social_links'));
    }

    public function test_only_people_who_may_edit_menus_can_manage_links(): void
    {
        $this->assertSame(302, $this->get('/admin/social')->status);
        $this->assertSame(302, $this->add()->status);
        $this->actingAsAdmin('menus@example.test', $this->makeRole('Menu person', ['manage_menus']));
        $this->assertSame(303, $this->add()->status);
        $this->actingAsAdmin('pages@example.test', $this->makeRole('Page person', ['edit_pages']));
        $this->assertSame(403, $this->get('/admin/social')->status);
        $this->assertSame(403, $this->add()->status);
        $this->assertSame(1, $this->count_('SELECT COUNT(*) FROM social_links'));
    }

    public function test_the_upgrade_keeps_the_addresses_saved_in_the_old_settings(): void
    {
        $this->db->exec("INSERT INTO settings (name, value) VALUES ('social.instagram','https://www.instagram.com/oslopack'),('social.linkedin',''),('social.facebook','https://www.facebook.com/oslopack') ON DUPLICATE KEY UPDATE value = VALUES(value)");
        foreach (preg_split('/;\s*$/m', file_get_contents(__DIR__ . '/../database/migrations/020_social_links.sql')) as $sql) {
            if (str_starts_with(ltrim($sql), 'INSERT') || str_starts_with(ltrim($sql), 'DELETE')) {
                $this->db->exec($sql);
            }
        }
        $links = (new SocialLinks($this->db))->all();
        $this->assertSame(['Instagram', 'Facebook'], array_column($links, 'label'));
        $this->assertSame(0, $this->count_("SELECT COUNT(*) FROM settings WHERE name LIKE 'social.%'"));
        $this->assertStringContainsString('instagram.com/oslopack', $this->get('/')->body);
    }
}
