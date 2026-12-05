<?php
namespace Oslo\Tests;

final class NavigationTest extends TestCase
{
    private function menu(string $menu, array $rows)
    {
        return $this->post('/admin/menus', ['menu' => $menu, 'label' => array_column($rows, 0), 'url' => array_column($rows, 1), 'level' => array_map(static fn ($r) => (string) ($r[2] ?? 0), $rows)]);
    }

    public function test_sub_items_in_the_main_navigation_become_a_dropdown(): void
    {
        $this->actingAsAdmin();
        $this->assertSame(303, $this->menu('main', [['Shop', '/products.html'], ['Cups', '/products.html?q=cup', 1], ['More <x>', ''], ['About', '/about.html', 1]])->status);
        $home = $this->get('/')->body;
        $this->assertStringContainsString('<div class="hd-dd"><a href="/products.html">Shop</a><button type="button" aria-expanded="false" aria-label="Shop submenu">', $home);
        $this->assertStringContainsString('<ul><li><a href="/products.html?q=cup">Cups</a></li></ul></div>', $home);
        // a heading without its own address is itself the button
        $this->assertStringContainsString('<div class="hd-dd"><button type="button" aria-expanded="false">More &lt;x&gt;', $home);
    }

    public function test_the_bottom_footer_links_are_a_menu(): void
    {
        $this->actingAsAdmin();
        $this->assertStringContainsString('<a href="/terms.html">Terms &amp; Conditions</a><a href="/shipping-policy.html">Shipping</a>', $this->get('/')->body);
        $this->assertSame(303, $this->menu('bottom', [['Imprint', '/about.html']])->status);
        $home = $this->get('/')->body;
        $this->assertStringContainsString('<a href="/about.html">Imprint</a></div>', $home);
        $this->assertStringNotContainsString('Terms &amp; Conditions', $home);
    }

    public function test_the_footer_buttons_can_be_changed_and_hidden(): void
    {
        $this->actingAsAdmin();
        $home = $this->get('/')->body;
        $this->assertStringContainsString('<a class="yk-btn" href="/request-for-quote.html">Request a quote →</a><a class="yk-btn o" href="https://wa.me/', $home);
        $this->assertSame(303, $this->post('/admin/settings/footer', ['footer_tagline' => 'Hello', 'footer_copyright' => 'x', 'footer_button1_text' => 'Call us', 'footer_button1_url' => '/contact.html', 'footer_button2_text' => '', 'footer_button2_url' => ''])->status);
        $home = $this->get('/')->body;
        $this->assertStringContainsString('<a class="yk-btn" href="/contact.html">Call us</a></div>', $home);
        $this->assertSame(422, $this->post('/admin/settings/footer', ['footer_tagline' => 'Hello', 'footer_copyright' => 'x', 'footer_button1_text' => 'Bad', 'footer_button1_url' => 'javascript:alert(1)'])->status);
    }
}
