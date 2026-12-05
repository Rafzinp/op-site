<?php
namespace Oslo\Tests;

use Oslo\Data\Menus;

final class MenusTest extends TestCase
{
    private function tree(string $menu): array
    {
        return array_map(static fn ($i) => [$i['label'], $i['url'], array_map(static fn ($c) => [$c['label'], $c['url']], $i['children'])], (new Menus($this->db))->all()[$menu]);
    }

    /** @param list<array{0: string, 1: string, 2?: int}> $rows label, address, level */
    private function save(string $menu, array $rows)
    {
        return $this->post('/admin/menus', ['menu' => $menu, 'label' => array_column($rows, 0), 'url' => array_column($rows, 1), 'level' => array_map(static fn ($r) => (string) ($r[2] ?? 0), $rows)]);
    }

    public function test_the_seeded_menus_are_the_links_the_site_came_with(): void
    {
        foreach (Menus::DEFAULTS as $menu => $items) {
            $this->assertSame($items, $this->tree($menu), $menu);
        }
        $home = $this->get('/')->body;
        $this->assertStringContainsString('<nav class="hd-nav" aria-label="Main"><a href="/products.html">Shop</a><a href="/industries.html">Industries</a>', $home);
        $this->assertStringContainsString('<details><summary>Industries</summary><a href="/industries.html">All industries</a>', $home);
        $this->assertStringContainsString('<h5>Help</h5><ul><li><a href="/shipping-policy.html">Delivery areas</a></li>', $home);
        $this->assertStringContainsString('<span class="hd-links"><a href="/industries.html">Industries</a><a href="/request-for-quote.html">Bulk deals</a><a href="/blog.html">Blog</a><a href="tel:', $home);
    }

    public function test_saved_links_show_on_every_public_page_in_the_right_place(): void
    {
        $this->actingAsAdmin();
        $this->assertSame(303, $this->save('main', [['Our shop', '/products.html'], ['Chat <us>', 'https://wa.me/97470188064'], ['Email', 'mailto:sales@example.test']])->status);
        $this->assertSame(303, $this->save('topbar', [['Deals', '/request-for-quote.html']])->status);
        $this->assertSame(303, $this->save('mobile', [['Products', '/products.html'], ['More', ''], ['Terms', '/terms.html', 1], ['Privacy', '/privacy-policy.html', 1]])->status);
        $this->assertSame(303, $this->save('footer', [['Learn', ''], ['Guides', '/blog.html', 1], ['Tel', 'tel:+97444328420', 1], ['Legal', '/terms.html'], ['Terms', '/terms.html', 1]])->status);
        foreach (['/', '/about.html', '/contact.html'] as $path) {
            $page = $this->get($path)->body;
            $this->assertStringContainsString('<nav class="hd-nav" aria-label="Main"><a href="/products.html">Our shop</a><a href="https://wa.me/97470188064" rel="noopener">Chat &lt;us&gt;</a><a href="mailto:sales@example.test">Email</a></nav>', $page, $path);
            $this->assertStringContainsString('<span class="hd-links"><a href="/request-for-quote.html">Deals</a><a href="tel:', $page, $path);
            $this->assertStringContainsString('<nav class="hd-main" aria-label="Menu"><a href="/products.html">Products</a><details><summary>More</summary><a href="/terms.html">Terms</a><a href="/privacy-policy.html">Privacy</a></details></nav>', $page, $path);
            $this->assertStringContainsString('<div class="yk-fg yk-fg4"><div><h5>Learn</h5><ul><li><a href="/blog.html">Guides</a></li><li><a href="tel:+97444328420">Tel</a></li></ul></div><div><h5><a href="/terms.html">Legal</a></h5><ul><li><a href="/terms.html">Terms</a></li></ul></div></div>', $page, $path);
        }
        $this->assertStringNotContainsString('Chat <us>', $this->get('/')->body);
        // the old top bar links are gone from the bar itself (the phrase also appears elsewhere on the page)
        $this->assertStringNotContainsString('<a href="/blog.html">Blog</a><a href="tel:', $this->get('/')->body);
    }

    public function test_the_editor_shows_every_menu_and_its_rows(): void
    {
        $this->actingAsAdmin();
        $page = $this->get('/admin/menus')->body;
        foreach (['Top bar links', 'Main navigation', 'Mobile menu', 'Footer links'] as $tab) {
            $this->assertStringContainsString(">$tab</a>", $page, $tab);
        }
        $this->assertStringContainsString('<a href="/admin/menus?menu=main" aria-current="true">', $page);
        $this->assertStringContainsString('value="Custom printing"', $page);
        $this->assertSame(6 + 3, substr_count($page, 'name="label[]"') - 1, 'six links and three blank rows (and one template row)');
        $footer = $this->get('/admin/menus', ['menu' => 'footer'])->body;
        $this->assertStringContainsString('<option value="1" selected>Sub-item</option>', $footer);
        // a menu without sub-items does not offer them
        $this->assertStringNotContainsString('>Sub-item</option>', $this->get('/admin/menus', ['menu' => 'topbar'])->body);
        $this->assertStringContainsString('value="Custom printing"', $this->get('/admin/menus', ['menu' => 'nonsense'])->body);
    }

    public function test_the_order_the_form_is_sent_in_is_the_order_on_the_site_and_blank_rows_remove_links(): void
    {
        $this->actingAsAdmin();
        $this->save('main', [['Contact', '/contact.html'], ['', ''], ['Shop', '/products.html'], ['', ''], ['', '']]);
        $this->assertSame([['Contact', '/contact.html', []], ['Shop', '/products.html', []]], $this->tree('main'));
        $this->assertSame(2, $this->count_("SELECT COUNT(*) FROM menu_items WHERE menu = 'main'"));
        // other menus were not touched
        $this->assertSame(Menus::DEFAULTS['footer'], $this->tree('footer'));
        $this->assertSame(Menus::DEFAULTS['topbar'], $this->tree('topbar'));
    }

    public function test_an_emptied_menu_leaves_the_page_working(): void
    {
        $this->actingAsAdmin();
        foreach (array_keys(Menus::MENUS) as $menu) {
            $this->assertSame(303, $this->save($menu, [['', '']])->status, $menu);
        }
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM menu_items'));
        $home = $this->get('/');
        $this->assertSame(200, $home->status);
        $this->assertStringContainsString('<nav class="hd-nav" aria-label="Main"></nav>', $home->body);
        $this->assertStringContainsString('<div class="yk-fg yk-fg4"></div>', $home->body);
    }

    public function test_bad_rows_are_refused_with_a_message_on_the_row_and_nothing_is_saved(): void
    {
        $this->actingAsAdmin();
        $cases = [
            'script link' => ['main', [['Bad', 'javascript:alert(1)']]],
            'data link' => ['main', [['Bad', 'data:text/html,<script>']]],
            'network path' => ['main', [['Bad', '//evil.test/x']]],
            'insecure' => ['main', [['Bad', 'http://insecure.test']]],
            'spaces' => ['main', [['Bad', '/a b']]],
            'quote' => ['main', [['Bad', '/a"onmouseover="x']]],
            'no label' => ['main', [['', '/products.html'], ['Ok', '/x']]],
            'long label' => ['main', [[str_repeat('a', 81), '/x']]],
            'sub in a flat menu' => ['bottom', [['A', '/a'], ['B', '/b', 1]]],
            'sub in top bar' => ['topbar', [['A', '/a'], ['B', '/b', 1]]],
            'first is sub' => ['mobile', [['A', '/a', 1]]],
            'no address' => ['main', [['A', '']]],
            'heading without links' => ['footer', [['A', '']]],
            'sub without address' => ['footer', [['A', ''], ['B', '', 1]]],
            'bad tel' => ['footer', [['A', ''], ['B', 'tel:abc', 1]]],
            'bad mail' => ['footer', [['A', ''], ['B', 'mailto:nobody', 1]]],
            'long address' => ['main', [['A', '/' . str_repeat('a', 300)]]],
        ];
        foreach ($cases as $name => [$menu, $rows]) {
            $r = $this->save($menu, $rows);
            $this->assertSame(422, $r->status, $name);
            $this->assertStringContainsString('class="err row-err"', $r->body, $name);
        }
        $this->assertSame(Menus::DEFAULTS['main'], $this->tree('main'));
        $this->assertSame(Menus::DEFAULTS['footer'], $this->tree('footer'));
        $this->assertSame(Menus::DEFAULTS['topbar'], $this->tree('topbar'));
    }

    public function test_typed_values_stay_in_the_form_after_an_error(): void
    {
        $this->actingAsAdmin();
        $page = $this->save('main', [['Keep me', '/products.html'], ['', ''], ['Bad one', 'javascript:x']])->body;
        $this->assertStringContainsString('value="Keep me"', $page);
        $this->assertStringContainsString('value="Bad one"', $page);
        $this->assertStringContainsString('Use a page such as /products.html', $page);
        $this->assertSame(1, substr_count($page, 'class="err row-err"'));
    }

    public function test_the_number_of_links_is_limited(): void
    {
        $this->actingAsAdmin();
        $many = array_map(static fn ($i) => ["Link $i", "/page-$i"], range(1, Menus::MAX_ITEMS + 1));
        $this->assertSame(422, $this->save('main', $many)->status);
        $this->assertSame(303, $this->save('main', array_slice($many, 0, Menus::MAX_ITEMS))->status);
    }

    public function test_arrays_of_the_wrong_shape_do_not_break_it(): void
    {
        $this->actingAsAdmin();
        $r = $this->post('/admin/menus', ['menu' => 'main', 'label' => [['x']], 'url' => 'not-an-array', 'level' => ['a' => []]]);
        $this->assertContains($r->status, [303, 422]);
        $this->assertSame(404, $this->post('/admin/menus', ['menu' => 'nope', 'label' => ['A'], 'url' => ['/a']])->status);
        $this->assertSame(404, $this->post('/admin/menus')->status);
    }

    public function test_restoring_the_defaults_puts_the_original_links_back(): void
    {
        $this->actingAsAdmin();
        $this->save('mobile', [['Only', '/only']]);
        $this->save('footer', [['Only', '/only']]);
        $this->assertSame(303, $this->post('/admin/menus/reset', ['menu' => 'mobile'])->status);
        $this->assertSame(Menus::DEFAULTS['mobile'], $this->tree('mobile'));
        $this->assertSame([['Only', '/only', []]], $this->tree('footer'));
        $this->assertSame(404, $this->post('/admin/menus/reset', ['menu' => 'nope'])->status);
    }

    public function test_the_menu_item_and_login_rules(): void
    {
        $this->assertSame(302, $this->get('/admin/menus')->status);
        $this->assertSame(302, $this->save('main', [['A', '/a']])->status);
        $this->assertSame(302, $this->post('/admin/menus/reset', ['menu' => 'main'])->status);
        $this->assertSame(Menus::DEFAULTS['main'], $this->tree('main'));
        $this->actingAsAdmin();
        preg_match_all('#<a href="([^"]+)" aria-current="page">#', $this->get('/admin/menus', ['menu' => 'footer'])->body, $m);
        $this->assertSame(['/admin/menus'], $m[1]);
    }

    public function test_changes_are_in_the_activity_log(): void
    {
        $this->actingAsAdmin();
        $this->save('footer', [['A', '/a']]);
        $this->post('/admin/menus/reset', ['menu' => 'footer']);
        $rows = $this->db->query('SELECT action, subject, details FROM activity_log ORDER BY id')->fetchAll(\PDO::FETCH_NUM);
        $this->assertSame([['Update', 'menu', 'footer'], ['Reset', 'menu', 'footer']], $rows);
    }

    public function test_validurl(): void
    {
        foreach (['/', '/a/b.html?x=1', 'https://example.test/x', 'mailto:a@b.test', 'tel:+974 4432 8420', '#top'] as $ok) {
            $this->assertTrue(Menus::validUrl($ok), $ok);
        }
        foreach (['', 'a', '//x', 'http://x.test', 'javascript:1', 'JAVASCRIPT:1', 'vbscript:1', "/a\nb", '/a<b', 'https://', 'mailto:x', 'tel:'] as $bad) {
            $this->assertFalse(Menus::validUrl($bad), $bad);
        }
    }

    public function test_the_editor_script_moves_and_drags_rows(): void
    {
        $js = file_get_contents(__DIR__ . '/../public/assets/js/admin.js');
        foreach (['data-menu-rows', 'data-move', 'data-remove', 'data-add-row', 'dragstart', 'dragover'] as $needle) {
            $this->assertStringContainsString($needle, $js, $needle);
        }
        $this->actingAsAdmin();
        $page = $this->get('/admin/menus')->body;
        $this->assertDoesNotMatchRegularExpression('#\son[a-z]+="#i', $page);
    }
}
