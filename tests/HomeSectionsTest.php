<?php
namespace Oslo\Tests;

use Oslo\Site\Sections;

final class HomeSectionsTest extends TestCase
{
    private function blocks(): array
    {
        return array_map(static fn (array $s): array => ['type' => $s['type'], 'visible' => (string) $s['visible'], 'place' => 'bottom', 'data' => $s['data']], Sections::homeDefaults());
    }

    private function save(array $blocks, string $do = 'save')
    {
        return $this->post('/admin/sections', ['path' => '/index.html', 's' => $blocks, 'do' => $do]);
    }

    public function test_the_editor_starts_with_the_original_blocks(): void
    {
        $this->actingAsAdmin();
        $body = $this->get('/admin/sections', ['path' => '/index.html'])->body;
        $this->assertStringContainsString('value="Packaging that performs. Priced by the carton."', $body);
        $this->assertStringContainsString('Do you deliver across Qatar? | Yes.', $body);
        $this->assertStringNotContainsString('value="remove:', $body);
        // saving the originals unchanged is accepted and the page stays the same
        $before = $this->main($this->get('/')->body);
        $this->assertSame(303, $this->save($this->blocks())->status);
        $this->assertSame($before, $this->main($this->get('/')->body));
    }

    private function main(string $html): string
    {
        return substr($html, strpos($html, '<div class="pad"><section class="hero">'), strpos($html, '</main>') - strpos($html, '<div class="pad"><section class="hero">'));
    }

    public function test_headings_pictures_buttons_and_lists_can_be_changed(): void
    {
        $this->actingAsAdmin();
        $blocks = $this->blocks();
        $blocks[0]['data']['heading'] = 'New <big> headline';
        $blocks[0]['data']['image'] = '/uploads/media/hero.webp';
        $blocks[array_key_last($blocks)]['data']['items'] = "Open on Friday? | No | closed.\nSecond? | Yes.";
        $this->assertSame(303, $this->save($blocks)->status);
        $home = $this->get('/')->body;
        $this->assertStringContainsString('<h1 aria-label="New &lt;big&gt; headline"><span class="w"><span style="--i:0">New</span></span> <span class="w"><span style="--i:1">&lt;big&gt;</span></span>', $home);
        $this->assertStringContainsString('src="/uploads/media/hero.webp"', $home);
        $this->assertStringContainsString('<div class="acc open"><div class="ah">Open on Friday?</div><p>No | closed.</p></div>', $home);
    }

    public function test_blocks_can_be_hidden_reordered_and_mixed_with_new_sections_then_restored(): void
    {
        $this->actingAsAdmin();
        $blocks = $this->blocks();
        $blocks[2]['visible'] = '0';
        array_splice($blocks, 3, 0, [['type' => 'cta', 'visible' => '1', 'data' => ['heading' => 'Ramadan offers', 'text' => '', 'button' => '', 'url' => '']]]);
        [$blocks[4], $blocks[5]] = [$blocks[5], $blocks[4]];
        $this->assertSame(303, $this->save($blocks)->status);
        $home = $this->get('/')->body;
        $this->assertStringNotContainsString('Packaging for every kitchen in Qatar', $home);
        $this->assertStringContainsString('Ramadan offers', $home);
        $this->assertLessThan(strpos($home, 'Committed to quality'), strpos($home, 'Shop by brand'));
        $this->assertSame(1, substr_count($home, '<main>'));
        $this->assertSame(303, $this->save([], 'reset')->status);
        $this->assertStringContainsString('Packaging for every kitchen in Qatar', $this->get('/')->body);
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM page_sections'));
    }

    public function test_a_home_block_left_out_of_a_save_is_hidden_not_lost_and_bad_values_are_refused(): void
    {
        $this->actingAsAdmin();
        $this->assertSame(303, $this->save(array_slice($this->blocks(), 0, 2))->status);
        $this->assertSame(count(Sections::homeDefaults()), $this->count_('SELECT COUNT(*) FROM page_sections'));
        $this->assertStringNotContainsString('Shop by brand', $this->get('/')->body);
        $blocks = $this->blocks();
        $blocks[0]['data']['chips'] = 'Bad | javascript:alert(1)';
        $this->assertSame(422, $this->save($blocks)->status);
        $this->assertSame(422, $this->save([$this->blocks()[0], $this->blocks()[0]])->status);
    }
}
