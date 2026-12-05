<?php
namespace Oslo\Tests;

use Oslo\Data\PageSections;
use Oslo\Site\Seo;

final class PageSectionsTest extends TestCase
{
    private function section(string $type, array $data, string $place = 'bottom', string $visible = '1'): array
    {
        return ['type' => $type, 'place' => $place, 'visible' => $visible, 'data' => $data];
    }

    private function save(string $path, array $sections, string $do = 'save')
    {
        return $this->post('/admin/sections', ['path' => $path, 's' => $sections, 'do' => $do]);
    }

    private function page(string $slug = 'offers', int $published = 1): int
    {
        return (new \Oslo\Data\SitePages($this->db))->save(null, $slug, 'Offers', 'Intro words.', (bool) $published);
    }

    public function test_sections_of_every_type_appear_on_a_new_page_in_order(): void
    {
        $this->actingAsAdmin();
        $this->page();
        $this->assertSame(303, $this->save('/offers.html', [
            $this->section('cta', ['heading' => 'Order <now>', 'text' => 'Today.', 'button' => 'Quote', 'url' => '/request-for-quote.html']),
            $this->section('text', ['heading' => 'About', 'body' => '**Strong** words']),
            $this->section('image', ['image' => '/assets/img/cup.jpg', 'alt' => 'A cup', 'caption' => 'Our cup']),
            $this->section('banner', ['heading' => 'Big banner', 'text' => '', 'image' => '', 'button' => '', 'url' => '']),
            $this->section('text', ['heading' => 'Secret', 'body' => ''], 'bottom', '0'),
        ])->status);
        $body = $this->get('/offers.html')->body;
        $this->assertStringContainsString('<h2>Order &lt;now&gt;</h2><p>Today.</p><a class="ps-btn" href="/request-for-quote.html">Quote</a>', $body);
        $this->assertStringContainsString('<p><strong>Strong</strong> words</p>', $body);
        $this->assertStringContainsString('<img src="/assets/img/cup.jpg" alt="A cup" loading="lazy" decoding="async"><figcaption>Our cup</figcaption>', $body);
        $this->assertStringNotContainsString('Secret', $body);
        $this->assertLessThan(strpos($body, 'Big banner'), strpos($body, 'Order &lt;now&gt;'));
        $this->assertGreaterThan(strpos($body, 'Intro words.'), strpos($body, 'Order &lt;now&gt;'));
        $this->assertStringContainsString('/assets/css/page-sections.css', $body);
    }

    public function test_built_in_pages_take_sections_at_the_top_and_the_bottom(): void
    {
        $this->actingAsAdmin();
        foreach (array_keys(Seo::pages()) as $path) {
            if ($path === '/index.html' || $this->get($path)->status !== 200) {
                continue;
            }
            $this->assertSame(303, $this->save($path, [$this->section('text', ['heading' => 'Lower block', 'body' => '']), $this->section('text', ['heading' => 'Upper block', 'body' => ''], 'top')])->status, $path);
            $body = $this->get($path)->body;
            $this->assertStringContainsString('Upper block', $body, $path);
            $this->assertLessThan(strpos($body, 'Lower block'), strpos($body, 'Upper block'), $path);
        }
    }

    public function test_adding_moving_and_removing_change_the_form_but_save_nothing(): void
    {
        $this->actingAsAdmin();
        $this->page();
        $two = [$this->section('text', ['heading' => 'First', 'body' => '']), $this->section('text', ['heading' => 'Second', 'body' => ''])];
        $down = $this->save('/offers.html', $two, 'down:0');
        $this->assertSame(200, $down->status);
        $this->assertLessThan(strpos($down->body, 'value="First"'), strpos($down->body, 'value="Second"'));
        $this->assertStringNotContainsString('value="First"', $this->save('/offers.html', $two, 'remove:0')->body);
        $added = $this->post('/admin/sections', ['path' => '/offers.html', 's' => $two, 'do' => 'add', 'add' => 'cta']);
        $this->assertStringContainsString('name="s[2][type]" value="cta"', $added->body);
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM page_sections'));
    }

    public function test_unsafe_or_empty_values_are_refused(): void
    {
        $this->actingAsAdmin();
        $this->page();
        $bad = [
            $this->section('cta', ['heading' => 'x', 'button' => 'Go', 'url' => 'javascript:alert(1)']),
            $this->section('image', ['image' => 'https://evil.test/x.png']),
            $this->section('image', ['image' => '/uploads/../config.php']),
            $this->section('image', ['image' => '', 'alt' => 'no picture']),
            $this->section('text', ['heading' => '', 'body' => '']),
            $this->section('home_hero', ['heading' => 'Only on the home page']),
            $this->section('nonsense', ['heading' => 'x']),
            $this->section('cta', ['heading' => str_repeat('a', 201)]),
        ];
        foreach ($bad as $i => $section) {
            $this->assertSame(422, $this->save('/offers.html', [$section])->status, (string) $i);
        }
        $this->assertSame(404, $this->save('/no-such.html', [])->status);
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM page_sections'));
    }

    public function test_sections_follow_a_renamed_page_and_go_when_it_is_deleted(): void
    {
        $this->actingAsAdmin();
        $id = $this->page();
        $this->save('/offers.html', [$this->section('text', ['heading' => 'Kept', 'body' => ''])]);
        $this->post("/admin/pages/$id", ['title' => 'Offers', 'slug' => 'deals', 'content' => '', 'published' => '1']);
        $this->assertStringContainsString('Kept', $this->get('/deals.html')->body);
        $this->post("/admin/pages/$id/trash");
        $this->post("/admin/pages/$id/delete");
        $this->assertSame([], (new PageSections($this->db))->all('/deals.html'));
    }

    public function test_preview_shows_unsaved_changes_and_saves_nothing(): void
    {
        $this->actingAsAdmin();
        $id = $this->page();
        $r = $this->post('/admin/preview/sections', ['path' => '/offers.html', 's' => [$this->section('text', ['heading' => 'Not yet saved', 'body' => ''])]]);
        $this->assertSame([200, 'no-store'], [$r->status, $r->headers['Cache-Control']]);
        $this->assertStringContainsString('Not yet saved', $r->body);
        $this->assertStringContainsString('Preview of unsaved changes', $r->body);
        $this->assertStringContainsString('<meta name="robots" content="noindex', $r->body);
        $r = $this->post('/admin/preview/page', ['id' => (string) $id, 'title' => 'New title', 'content' => 'New words.']);
        $this->assertStringContainsString('New title</h1>', $r->body);
        $this->assertStringContainsString('New words.', $r->body);
        $r = $this->post('/admin/preview/page-content', ['path' => '/about.html', 'intro' => 'Unsaved intro.', 'extra' => '']);
        $this->assertStringContainsString('Unsaved intro.', $r->body);
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM page_sections'));
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM page_content'));
        $this->assertStringNotContainsString('New words.', $this->get('/offers.html')->body);
        $this->assertSame(404, $this->post('/admin/preview/sections', ['path' => '/no-such.html'])->status);
    }

    public function test_a_picture_in_use_cannot_be_removed_from_under_a_section_or_a_social_link(): void
    {
        $this->actingAsAdmin();
        $this->page();
        $this->save('/offers.html', [$this->section('image', ['image' => '/uploads/media/a.webp'])]);
        (new \Oslo\Data\SocialLinks($this->db))->save(null, ['platform' => 'custom', 'label' => 'Shop', 'url' => 'https://example.com', 'icon_path' => '/uploads/social/b.webp', 'in_header' => 1, 'in_footer' => 1, 'enabled' => 1]);
        $media = new \Oslo\Data\Media($this->db);
        $this->assertSame(['a section on /offers.html'], $media->usedBy('/uploads/media/a.webp'));
        $this->assertSame(['social link Shop'], $media->usedBy('/uploads/social/b.webp'));
    }

    public function test_only_people_who_may_edit_pages_can_use_sections_and_preview(): void
    {
        $this->page();
        $this->assertSame(302, $this->get('/admin/sections', ['path' => '/offers.html'])->status);
        $this->assertSame(302, $this->post('/admin/preview/sections', ['path' => '/offers.html'])->status);
        $this->actingAsAdmin('menus@example.test', $this->makeRole('Menu person', ['manage_menus']));
        $this->assertSame(403, $this->get('/admin/sections', ['path' => '/offers.html'])->status);
        $this->assertSame(403, $this->save('/offers.html', [])->status);
        $this->actingAsAdmin('pages@example.test', $this->makeRole('Page person', ['edit_pages']));
        $this->assertSame(200, $this->get('/admin/sections', ['path' => '/offers.html'])->status);
        $this->assertSame(419, $this->post('/admin/preview/sections', ['path' => '/offers.html'], [], false)->status);
    }
}
