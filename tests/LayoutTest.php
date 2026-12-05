<?php
namespace Oslo\Tests;

use PHPUnit\Framework\Attributes\DataProvider;

final class LayoutTest extends TestCase
{
    public static function pages(): array
    {
        $paths = ['/', '/index.html', '/about.html', '/blog.html', '/blog-article.html', '/brands.html', '/category-eco-bagasse.html', '/contact.html',
            '/faqs.html', '/industries.html', '/industries/cafes.html', '/industries/hotels.html', '/industries/restaurants.html', '/privacy-policy.html',
            '/products.html', '/refund-policy.html', '/request-for-quote.html', '/reviews.html', '/search.html', '/shipping-policy.html', '/terms.html',
            '/thank-you.html', '/wishlist.html'];
        return array_combine($paths, array_map(static fn ($p) => [$p], $paths));
    }

    #[DataProvider('pages')]
    public function test_fixed_page_renders_without_sample_content(string $path): void
    {
        $r = $this->get($path);
        $this->assertSame(200, $r->status);
        foreach (['126 reviews', 'Layla A.', 'OP-20481', 'Client logo', 'Founder / Managing Director', 'Save as draft', 'quotes-history',
            'Newsletter', 'Trusted by kitchens', 'assets/img/logos', 'Demo form: submissions', 'Download catalogue', '<a>Instagram</a>'] as $banned) {
            $this->assertStringNotContainsString($banned, $r->body, "$path shows $banned");
        }
        $this->assertStringContainsString('name="csrf-token"', $r->body);
        $this->assertStringContainsString('id="hd-menu"', $r->body);
        $this->assertStringContainsString('class="yk-footer"', $r->body);
        $this->assertDoesNotMatchRegularExpression('#(?:src|href)="(?:\.\./)?assets/#', $r->body, 'asset links must be root-absolute');
        $this->assertDoesNotMatchRegularExpression('#href="(?:\.\./)?[a-z-]+\.html#', $r->body, 'page links must be root-absolute');
    }

    public function test_every_local_asset_and_page_link_resolves(): void
    {
        $missing = [];
        foreach (array_keys(self::pages()) as $path) {
            preg_match_all('#(?:src|href)="(/[^"\#?]*)#', $this->get($path)->body, $m);
            foreach (array_unique($m[1]) as $url) {
                if (str_starts_with($url, '/assets/')) {
                    is_file(__DIR__ . '/../public' . $url) || $missing[] = "$path -> $url";
                } elseif (str_ends_with($url, '.html') && $this->get($url)->status >= 400) {
                    $missing[] = "$path -> $url";
                }
            }
        }
        $this->assertSame([], $missing);
    }

    public function test_quote_history_is_not_published(): void
    {
        $this->assertSame(404, $this->get('/quotes-history.html')->status);
    }

    public function test_contact_number_changes_everywhere(): void
    {
        $this->actingAsAdmin();
        $this->saveBusiness(['contact.mobile_2' => '+974 5000 1234']);
        foreach (['/', '/about.html', '/contact.html'] as $path) {
            $body = $this->get($path)->body;
            $this->assertStringContainsString('+974 5000 1234', $body, $path);
            $this->assertStringNotContainsString('+974 7018 8064', $body, $path);
        }
        $this->assertStringContainsString('tel:+97450001234', $this->get('/about.html')->body);
    }

    public function test_announcement_changes_and_is_escaped(): void
    {
        $this->actingAsAdmin();
        $r = $this->post('/admin/announcement', ['announce_delivery_line' => '<script>alert(1)</script>', 'announce_deal_text' => 'New deal', 'announce_deal_url' => '/products.html']);
        $this->assertSame(303, $r->status);
        $body = $this->get('/about.html')->body;
        $this->assertStringContainsString('New deal', $body);
        $this->assertStringContainsString('&lt;script&gt;alert(1)', $body);
        $this->assertStringNotContainsString('<script>alert(1)', $body);
    }

    public function test_deal_link_must_be_local_or_https(): void
    {
        $this->actingAsAdmin();
        foreach (['javascript:alert(1)', '//evil.test', 'http://example.test', 'data:text/html,x', '/\\evil.test'] as $bad) {
            $r = $this->post('/admin/announcement', ['announce_delivery_line' => 'a', 'announce_deal_text' => 'b', 'announce_deal_url' => $bad]);
            $this->assertSame(422, $r->status, $bad);
        }
        $r = $this->post('/admin/announcement', ['announce_delivery_line' => 'a', 'announce_deal_text' => 'b', 'announce_deal_url' => 'https://example.test/x']);
        $this->assertSame(303, $r->status);
    }

    public function test_signed_out_cannot_change_settings(): void
    {
        $this->post('/admin/announcement', ['announce_delivery_line' => 'hacked', 'announce_deal_text' => 'x', 'announce_deal_url' => '/']);
        $this->assertStringNotContainsString('hacked', $this->get('/')->body);
    }

    public function test_notification_email_must_be_valid(): void
    {
        $this->actingAsAdmin();
        $this->assertSame(422, $this->saveBusiness(['notify.email' => 'nope'])->status);
    }

    private function saveBusiness(array $change)
    {
        $values = $change + (new \Oslo\Data\Settings($this->db))->all();
        $post = [];
        foreach ($values as $key => $value) {
            if (!str_starts_with($key, 'announce.')) {
                $post[str_replace('.', '_', $key)] = $value;
            }
        }
        return $this->post('/admin/business', $post);
    }
}
