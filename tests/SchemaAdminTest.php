<?php
namespace Oslo\Tests;

final class SchemaAdminTest extends TestCase
{
    private function types(string $html): array
    {
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);
        return array_map(static fn ($j) => json_decode($j, true)['@type'], $m[1]);
    }

    private function edit(string $path, string $mode, string $custom = '')
    {
        return $this->post('/admin/schema/edit', ['path' => $path, 'mode' => $mode, 'custom' => $custom]);
    }

    public function test_off_removes_the_page_schema_and_automatic_brings_it_back(): void
    {
        $this->actingAsAdmin();
        $this->assertSame(['Organization', 'WebSite'], $this->types($this->get('/')->body));
        $this->assertSame(303, $this->edit('/index.html', 'off')->status);
        $this->assertSame([], $this->types($this->get('/')->body));
        $this->edit('/index.html', 'auto');
        $this->assertSame(['Organization', 'WebSite'], $this->types($this->get('/')->body));
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM seo_meta'));
    }

    public function test_custom_json_replaces_the_automatic_schema(): void
    {
        $this->actingAsAdmin();
        $this->edit('/about.html', 'custom', '{"@type":"AboutPage","name":"About oslopack"}');
        $html = $this->get('/about.html')->body;
        $this->assertSame(['AboutPage'], $this->types($html));
        $this->assertStringContainsString('"@context":"https://schema.org"', $html);
        // a list of objects works too
        $this->edit('/about.html', 'custom', '[{"@type":"LocalBusiness"},{"@type":"FAQPage"}]');
        $this->assertSame(['LocalBusiness', 'FAQPage'], $this->types($this->get('/about.html')->body));
        // the text is kept when the mode goes back to automatic
        $this->edit('/about.html', 'auto', '{"@type":"AboutPage"}');
        $this->assertSame(['BreadcrumbList'], $this->types($this->get('/about.html')->body));
        $this->assertStringContainsString('AboutPage', $this->get('/admin/schema/edit', ['path' => '/about.html'])->body);
    }

    public function test_invalid_custom_json_is_refused_and_nothing_is_saved(): void
    {
        $this->actingAsAdmin();
        foreach (['', 'not json', '{"name":"no type"}', '[]', '"text"', '[1,2]', str_repeat('a', 20001)] as $bad) {
            $this->assertSame(422, $this->edit('/about.html', 'custom', $bad)->status, substr($bad, 0, 20));
        }
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM seo_meta'));
        $this->assertSame(404, $this->edit('/not-a-page', 'off')->status);
    }

    public function test_custom_json_cannot_break_out_of_the_script_block(): void
    {
        $this->actingAsAdmin();
        $this->edit('/about.html', 'custom', '{"@type":"Thing","name":"</script><b>x</b>"}');
        $html = $this->get('/about.html')->body;
        $this->assertStringNotContainsString('</script><b>', $html);
        $this->assertSame(1, substr_count($html, 'application/ld+json'));
    }

    public function test_site_wide_switches_turn_each_type_off(): void
    {
        $this->actingAsAdmin();
        $this->makeProduct('Hot cup lids');
        $all = ['legal_name' => '', 'founded' => '', 'logo' => '', 'profiles' => ''];
        $post = fn (array $on) => $this->post('/admin/schema/settings', ['schema_legal_name' => '', 'schema_founded' => '', 'schema_logo' => '', 'schema_profiles' => ''] + $on);
        $this->assertSame(303, $post(['schema_organization' => '1', 'schema_website' => '1', 'schema_breadcrumbs' => '1', 'schema_product' => '1'])->status);
        $this->assertSame(['BreadcrumbList', 'Product'], $this->types($this->get('/product/hot-cup-lids')->body));

        $post(['schema_organization' => '1', 'schema_website' => '1', 'schema_breadcrumbs' => '1']);
        $this->assertSame(['BreadcrumbList'], $this->types($this->get('/product/hot-cup-lids')->body));
        $post(['schema_organization' => '1', 'schema_website' => '1']);
        $this->assertSame([], $this->types($this->get('/product/hot-cup-lids')->body));
        $this->assertSame([], $this->types($this->get('/about.html')->body));
        $this->assertSame(['Organization', 'WebSite'], $this->types($this->get('/')->body));
        $post([]);
        $this->assertSame([], $this->types($this->get('/')->body));
    }

    public function test_organization_details_appear_in_the_home_page_schema(): void
    {
        $this->actingAsAdmin();
        $r = $this->post('/admin/schema/settings', [
            'schema_organization' => '1', 'schema_legal_name' => 'Oslopack Trading WLL', 'schema_founded' => '2011', 'schema_logo' => 'https://cdn.example.test/logo.png',
            'schema_profiles' => "https://www.instagram.com/oslopack\r\nhttps://www.linkedin.com/company/oslopack\r\n",
        ]);
        $this->assertSame(303, $r->status);
        preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $this->get('/')->body, $m);
        $org = json_decode($m[1], true);
        $this->assertSame('Oslopack Trading WLL', $org['legalName']);
        $this->assertSame('2011', $org['foundingDate']);
        $this->assertSame('https://cdn.example.test/logo.png', $org['logo']);
        $this->assertSame(['https://www.instagram.com/oslopack', 'https://www.linkedin.com/company/oslopack'], $org['sameAs']);
    }

    public function test_bad_organization_details_are_refused(): void
    {
        $this->actingAsAdmin();
        foreach ([['schema_founded' => '11'], ['schema_logo' => 'javascript:x'], ['schema_profiles' => 'http://insecure.test'], ['schema_profiles' => 'not a link'], ['schema_legal_name' => str_repeat('a', 121)]] as $bad) {
            $this->assertSame(422, $this->post('/admin/schema/settings', $bad + ['schema_organization' => '1'])->status, json_encode($bad));
        }
        $this->assertSame('', $this->db->query("SELECT value FROM settings WHERE name = 'schema.founded'")->fetchColumn());
    }

    public function test_the_list_and_editor_show_modes_and_automatic_output(): void
    {
        $this->actingAsAdmin();
        $this->makeProduct('Hot cup lids');
        $this->edit('/about.html', 'off');
        $pages = $this->get('/admin/schema')->body;
        $this->assertStringContainsString('About us', $pages);
        $this->assertStringContainsString('Off', $pages);
        $this->assertStringNotContainsString('Hot cup lids', $pages);
        $this->assertStringContainsString('Hot cup lids', $this->get('/admin/schema', ['tab' => 'products'])->body);
        $this->assertStringNotContainsString('About us', $this->get('/admin/schema', ['q' => 'contact'])->body);
        $editor = $this->get('/admin/schema/edit', ['path' => '/product/hot-cup-lids'])->body;
        $this->assertStringContainsString('&quot;@type&quot;: &quot;Product&quot;', $editor);
        $this->assertSame(404, $this->get('/admin/schema/edit', ['path' => '/product/missing'])->status);
    }

    public function test_schema_screens_need_a_signed_in_admin(): void
    {
        foreach (['/admin/schema', '/admin/schema/edit', '/admin/schema/settings'] as $path) {
            $this->assertSame(302, $this->get($path)->status, $path);
        }
        $this->assertSame(302, $this->edit('/about.html', 'off')->status);
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM seo_meta'));
    }

    public function test_page_seo_edits_keep_the_schema_choice(): void
    {
        $this->actingAsAdmin();
        $this->edit('/about.html', 'off');
        $this->post('/admin/seo/edit', ['path' => '/about.html', 'title' => 'About Oslopack']);
        $this->post('/admin/seo/edit', ['path' => '/about.html', 'title' => '']);
        $this->assertSame('off', $this->db->query("SELECT schema_mode FROM seo_meta WHERE path = '/about.html'")->fetchColumn());
        $this->assertSame([], $this->types($this->get('/about.html')->body));
    }
}
