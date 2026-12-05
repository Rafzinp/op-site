<?php
namespace Oslo\Tests;

final class SeoTest extends TestCase
{
    private function jsonld(string $html): array
    {
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);
        return array_map(static fn (string $j) => json_decode($j, true, 512, JSON_THROW_ON_ERROR), $m[1]);
    }

    private function types(string $html): array
    {
        return array_column($this->jsonld($html), '@type');
    }

    public function test_robots_points_to_the_sitemap_and_keeps_the_admin_out(): void
    {
        $r = $this->get('/robots.txt');
        $this->assertSame(200, $r->status);
        $this->assertStringStartsWith('text/plain', $r->headers['Content-Type']);
        $this->assertStringContainsString("Disallow: /admin\n", $r->body);
        $this->assertStringContainsString('Sitemap: https://example.test/sitemap.xml', $r->body);
    }

    public function test_sitemap_lists_published_products_and_indexable_pages_only(): void
    {
        $this->makeProduct('Visible cup');
        $this->makeProduct('Draft cup', ['published' => 0]);
        $r = $this->get('/sitemap.xml');
        $this->assertSame(200, $r->status);
        $this->assertStringStartsWith('application/xml', $r->headers['Content-Type']);
        $xml = simplexml_load_string($r->body);
        $locs = array_map('strval', iterator_to_array($xml->url->loc ?? [], false));
        foreach ($xml->url as $url) {
            $locs[] = (string) $url->loc;
        }
        $this->assertContains('https://example.test/', $locs);
        $this->assertContains('https://example.test/product/visible-cup', $locs);
        $this->assertContains('https://example.test/about.html', $locs);
        $this->assertNotContains('https://example.test/product/draft-cup', $locs);
        $this->assertNotContains('https://example.test/index.html', $locs);
        $this->assertNotContains('https://example.test/search.html', $locs);
        $this->assertNotContains('https://example.test/thank-you.html', $locs);
        $this->assertMatchesRegularExpression('#<loc>https://example.test/product/visible-cup</loc><lastmod>\d{4}-\d{2}-\d{2}</lastmod>#', $r->body);
    }

    public function test_pages_carry_canonical_and_social_tags(): void
    {
        $html = $this->get('/about.html', ['utm_source' => 'x'])->body;
        $this->assertStringContainsString('<link rel="canonical" href="https://example.test/about.html">', $html);
        $this->assertStringContainsString('<meta property="og:title" content="About us | oslopack">', $html);
        $this->assertStringContainsString('<meta property="og:url" content="https://example.test/about.html">', $html);
        $this->assertStringContainsString('<meta property="og:image" content="https://example.test/assets/img/doop/', $html);
        $this->assertStringContainsString('<meta name="twitter:card" content="summary_large_image">', $html);
        $this->assertStringNotContainsString('name="robots"', $html);
        $this->assertStringContainsString('<link rel="canonical" href="https://example.test/">', $this->get('/')->body);
    }

    public function test_search_and_thank_you_are_hidden_from_search_engines(): void
    {
        foreach (['/search.html', '/thank-you.html', '/wishlist.html'] as $path) {
            $this->assertStringContainsString('<meta name="robots" content="noindex,follow">', $this->get($path)->body, $path);
        }
    }

    public function test_structured_data_for_business_breadcrumbs_and_products(): void
    {
        $this->assertSame(['Organization', 'WebSite'], $this->types($this->get('/')->body));
        $this->assertSame(['BreadcrumbList'], $this->types($this->get('/about.html')->body));

        $category = $this->lookup('categories', 'Paper cups');
        $this->makeProduct('Hot cup lids', ['price_qar' => '71.5', 'sku' => 'HL-1', 'category_id' => $category]);
        $blocks = $this->jsonld($this->get('/product/hot-cup-lids')->body);
        $this->assertSame(['BreadcrumbList', 'Product'], array_column($blocks, '@type'));
        $product = $blocks[1];
        $this->assertSame('Hot cup lids', $product['name']);
        $this->assertSame('HL-1', $product['sku']);
        $this->assertSame('QAR', $product['offers']['priceCurrency']);
        $this->assertSame('71.50', $product['offers']['price']);
        $this->assertSame('https://example.test/product/hot-cup-lids', $product['url']);
        $this->assertSame(['Home', 'Shop', 'Paper cups', 'Hot cup lids'], array_column($blocks[0]['itemListElement'], 'name'));
    }

    public function test_product_without_a_price_has_no_offer(): void
    {
        $this->makeProduct('Quote only', ['price_qar' => null]);
        $product = $this->jsonld($this->get('/product/quote-only')->body)[1];
        $this->assertArrayNotHasKey('offers', $product);
    }

    public function test_structured_data_cannot_break_out_of_its_script_block(): void
    {
        $this->makeProduct('Cup </script><b>x</b>');
        $html = $this->get('/product/cup-script-b-x-b')->body;
        $this->assertSame(2, substr_count($html, 'application/ld+json'));
        $this->assertStringNotContainsString('</script><b>', $html);
    }

    public function test_admin_overrides_title_description_image_and_noindex(): void
    {
        $this->actingAsAdmin();
        $r = $this->post('/admin/seo/edit', ['path' => '/about.html', 'title' => 'About Oslopack Qatar', 'description' => 'Custom text', 'image' => '/assets/img/cup.jpg', 'noindex' => '1']);
        $this->assertSame(303, $r->status);
        $html = $this->get('/about.html')->body;
        $this->assertStringContainsString('<title>About Oslopack Qatar</title>', $html);
        $this->assertStringContainsString('<meta name="description" content="Custom text">', $html);
        $this->assertStringContainsString('<meta property="og:image" content="https://example.test/assets/img/cup.jpg">', $html);
        $this->assertStringContainsString('<meta name="robots" content="noindex,follow">', $html);
        $this->assertStringNotContainsString('/about.html</loc>', $this->get('/sitemap.xml')->body);

        $this->post('/admin/seo/edit', ['path' => '/about.html', 'title' => '', 'description' => '', 'image' => '']);
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM seo_meta'));
        $this->assertStringContainsString('<title>About us | oslopack</title>', $this->get('/about.html')->body);
    }

    public function test_admin_can_edit_a_product_and_checks_input(): void
    {
        $this->actingAsAdmin();
        $this->makeProduct('Hot cup lids');
        $this->assertSame(200, $this->get('/admin/seo/edit', ['path' => '/product/hot-cup-lids'])->status);
        $this->assertSame(404, $this->get('/admin/seo/edit', ['path' => '/product/nothing'])->status);
        $this->assertSame(404, $this->post('/admin/seo/edit', ['path' => '/not-a-page', 'title' => 'x'])->status);
        $long = $this->post('/admin/seo/edit', ['path' => '/product/hot-cup-lids', 'title' => str_repeat('a', 71)]);
        $this->assertSame(422, $long->status);
        $this->assertSame(422, $this->post('/admin/seo/edit', ['path' => '/product/hot-cup-lids', 'image' => 'javascript:alert(1)'])->status);
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM seo_meta'));
        $this->post('/admin/seo/edit', ['path' => '/product/hot-cup-lids', 'title' => 'Black hot cup lids']);
        $this->assertStringContainsString('<title>Black hot cup lids</title>', $this->get('/product/hot-cup-lids')->body);
        $list = $this->get('/admin/seo');
        $this->assertStringContainsString('Black hot cup lids', $list->body);
        $this->assertStringContainsString('Hot cup lids', $list->body);
    }

    public function test_seo_screens_need_a_signed_in_admin(): void
    {
        $this->assertSame(302, $this->get('/admin/seo')->status);
        $this->assertSame(302, $this->get('/admin/tracking')->status);
        $this->assertSame(302, $this->post('/admin/seo/edit', ['path' => '/about.html', 'title' => 'x'])->status);
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM seo_meta'));
    }

    public function test_tracking_code_and_verification_are_validated_and_shown(): void
    {
        $this->actingAsAdmin();
        $this->assertStringNotContainsString('googletagmanager', $this->get('/')->body);
        $this->assertStringNotContainsString('google-site-verification', $this->get('/')->body);
        $this->assertStringNotContainsString('googletagmanager', $this->get('/')->headers['Content-Security-Policy']);

        $this->assertSame(422, $this->post('/admin/tracking', ['seo_ga4_id' => 'UA-1', 'seo_gsc_verification' => '', 'seo_default_image' => '/assets/img/cup.jpg'])->status);
        $this->assertSame(422, $this->post('/admin/tracking', ['seo_ga4_id' => '', 'seo_gsc_verification' => '<meta name="x">', 'seo_default_image' => '/assets/img/cup.jpg'])->status);
        $this->assertSame(422, $this->post('/admin/tracking', ['seo_ga4_id' => '', 'seo_gsc_verification' => '', 'seo_default_image' => ''])->status);

        $code = 'abcdefghijklmnopqrstuvwx_-1234';
        $this->assertSame(303, $this->post('/admin/tracking', ['seo_ga4_id' => 'G-ABC123XYZ9', 'seo_gsc_verification' => $code, 'seo_default_image' => '/assets/img/cup.jpg'])->status);
        $home = $this->get('/');
        $this->assertStringContainsString('<meta name="google-site-verification" content="' . $code . '">', $home->body);
        $this->assertStringContainsString('https://www.googletagmanager.com/gtag/js?id=G-ABC123XYZ9', $home->body);
        $this->assertStringContainsString('<script src="/assets/js/analytics.js" data-id="G-ABC123XYZ9" defer></script>', $home->body);
        $this->assertStringContainsString('script-src \'self\' https://www.googletagmanager.com', $home->headers['Content-Security-Policy']);
        $this->assertStringContainsString('<meta property="og:image" content="https://example.test/assets/img/cup.jpg">', $this->get('/about.html')->body);
        // the admin pages never carry the tracking tag
        $this->assertStringNotContainsString('googletagmanager', $this->get('/admin')->body);
    }
}
