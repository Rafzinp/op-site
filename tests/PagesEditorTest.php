<?php
namespace Oslo\Tests;

use Oslo\Data\SitePages;
use Oslo\Site\Content;

final class PagesEditorTest extends TestCase
{
    private function create(array $over = [])
    {
        return $this->post('/admin/pages/new', $over + ['title' => 'Delivery areas', 'slug' => '', 'content' => "## Where we deliver\n\nWe deliver across **Doha**.", 'published' => '1', 'meta_title' => '', 'meta_description' => '']);
    }

    private function page(string $slug): array
    {
        return $this->db->query('SELECT * FROM site_pages WHERE slug = ' . $this->db->quote($slug))->fetch() ?: [];
    }

    /** Signs the same admin in again after the session was cleared. */
    private function actingAs_again(): void
    {
        (new \Oslo\Security\AdminAuth($this->app))->establish((new \Oslo\Data\Admins($this->db))->find((int) $this->db->query("SELECT id FROM admin_users LIMIT 1")->fetchColumn()));
    }

    // ---- new pages -------------------------------------------------------

    public function test_a_new_page_gets_an_address_from_its_title_and_shows_on_the_website(): void
    {
        $this->actingAsAdmin();
        $r = $this->create();
        $this->assertSame([303, '/admin/pages'], [$r->status, $r->headers['Location']]);
        $this->assertNotEmpty($this->page('delivery-areas'));
        $live = $this->get('/delivery-areas.html');
        $this->assertSame(200, $live->status);
        foreach (['<h1 class="t"', 'Delivery areas', '<h2>Where we deliver</h2>', '<strong>Doha</strong>', '<title>Delivery areas | oslopack</title>', 'rel="canonical" href="https://example.test/delivery-areas.html"', 'class="mono"'] as $needle) {
            $this->assertStringContainsString($needle, $live->body, $needle);
        }
        $this->assertStringNotContainsString('name="robots"', $live->body);
        $this->assertStringContainsString('<meta name="description" content="Where we deliver We deliver across Doha.">', $live->body);
    }

    public function test_the_address_can_be_typed_and_is_checked(): void
    {
        $this->actingAsAdmin();
        $this->assertSame(303, $this->create(['title' => 'Anything', 'slug' => 'my-page'])->status);
        $this->assertSame(200, $this->get('/my-page.html')->status);
        foreach (['Bad Slug', '-x', 'x-', 'a--b', str_repeat('a', 81), 'about', 'index', 'products', 'search', 'admin', 'api', 'my-page', 'a/b', 'a.b', 'ünï'] as $bad) {
            $this->assertSame(422, $this->create(['title' => 'T', 'slug' => $bad])->status, $bad);
        }
        $this->assertSame(1, $this->count_('SELECT COUNT(*) FROM site_pages'));
        // an address that a redirect already uses is refused
        $this->post('/admin/redirects/new', ['from' => '/old.html', 'to' => '/about.html', 'code' => '301']);
        $this->assertSame(422, $this->create(['title' => 'T', 'slug' => 'old'])->status);
    }

    public function test_title_and_size_limits(): void
    {
        $this->actingAsAdmin();
        foreach ([['title' => ''], ['title' => str_repeat('a', 161)], ['content' => str_repeat('a', 60001)], ['meta_title' => str_repeat('a', 71)], ['meta_description' => str_repeat('a', 301)]] as $bad) {
            $this->assertSame(422, $this->create($bad)->status, json_encode(array_map(fn ($v) => strlen($v), $bad)));
        }
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM site_pages'));
        $page = $this->create(['title' => 'Keep this text', 'content' => 'And this', 'meta_title' => str_repeat('a', 71)])->body;
        $this->assertStringContainsString('Keep this text', $page);
        $this->assertStringContainsString('And this', $page);
    }

    public function test_drafts_are_invisible_to_visitors_and_a_preview_for_the_admin(): void
    {
        $this->actingAsAdmin();
        $this->create(['published' => '0']);
        $this->assertStringNotContainsString('delivery-areas', $this->get('/sitemap.xml')->body);
        $preview = $this->get('/delivery-areas.html');
        $this->assertSame(200, $preview->status);
        $this->assertStringContainsString('Draft preview', $preview->body);
        $this->assertStringContainsString('<meta name="robots" content="noindex,follow">', $preview->body);
        $this->assertSame('no-store', $preview->headers['Cache-Control']);
        // signed out, the same address is "not found"
        $this->session->remove('admin_id');
        $this->assertSame(404, $this->get('/delivery-areas.html')->status);
        $this->actingAs_again();
        $id = (int) $this->page('delivery-areas')['id'];
        $this->post("/admin/pages/$id", ['title' => 'Delivery areas', 'slug' => 'delivery-areas', 'content' => 'x', 'published' => '1']);
        $this->session->remove('admin_id');
        $this->assertSame(200, $this->get('/delivery-areas.html')->status);
    }

    public function test_editing_keeps_the_page_working_and_a_new_address_gets_a_redirect(): void
    {
        $this->actingAsAdmin();
        $this->create(['meta_title' => 'Custom search title for delivery']);
        $id = (int) $this->page('delivery-areas')['id'];
        $this->assertSame(303, $this->post("/admin/pages/$id", ['title' => 'Where we deliver', 'slug' => 'where-we-deliver', 'content' => 'New text', 'published' => '1', 'meta_title' => 'Custom search title for delivery', 'meta_description' => ''])->status);
        $this->assertSame(200, $this->get('/where-we-deliver.html')->status);
        $old = $this->get('/delivery-areas.html');
        $this->assertSame([301, '/where-we-deliver.html'], [$old->status, $old->headers['Location']]);
        $this->assertStringContainsString('<title>Custom search title for delivery</title>', $this->get('/where-we-deliver.html')->body);
        $form = $this->get("/admin/pages/$id")->body;
        $this->assertStringContainsString('value="Where we deliver"', $form);
        $this->assertStringContainsString('New text', $form);
        $this->assertSame(404, $this->get('/admin/pages/99999')->status);
        $this->assertSame(404, $this->post('/admin/pages/99999', ['title' => 'x'])->status);
    }

    public function test_deleting_works_only_from_the_trash_and_restoring_gives_a_draft(): void
    {
        $this->actingAsAdmin();
        $this->create();
        $id = (int) $this->page('delivery-areas')['id'];
        $this->post("/admin/pages/$id/delete");
        $this->assertSame(1, $this->count_('SELECT COUNT(*) FROM site_pages'), 'a live page is not deleted');
        $this->post("/admin/pages/$id/trash");
        $this->post("/admin/pages/$id/restore");
        $this->assertSame([0, null], [(int) $this->page('delivery-areas')['published'], $this->page('delivery-areas')['deleted_at']]);
        $this->assertSame(404, $this->post('/admin/pages/99999/trash')->status);
        $this->post("/admin/pages/$id/trash");
        $this->post("/admin/pages/$id/delete");
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM site_pages'));
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM seo_meta'));
    }

    public function test_a_page_in_the_trash_keeps_its_address_so_restoring_always_works(): void
    {
        $this->actingAsAdmin();
        $this->create();
        $first = (int) $this->page('delivery-areas')['id'];
        $this->post("/admin/pages/$first/trash");
        $this->assertSame(404, $this->get('/delivery-areas.html')->status);
        $again = $this->create();
        $this->assertSame(422, $again->status);
        $this->assertStringContainsString('A page in the trash uses this address', $again->body);
        $this->post("/admin/pages/$first/restore");
        $this->assertStringContainsString('Restored as a draft', $this->session->get('flash'));
        $this->assertNull($this->db->query("SELECT deleted_at FROM site_pages WHERE id = $first")->fetchColumn());
        // and after deleting it for good the address is free
        $this->post("/admin/pages/$first/trash");
        $this->post("/admin/pages/$first/delete");
        $this->assertSame(303, $this->create()->status);
    }

    public function test_new_pages_are_in_the_sitemap_the_seo_and_schema_lists_and_the_page_counts(): void
    {
        $this->actingAsAdmin();
        $this->create();
        $this->create(['title' => 'Hidden one', 'published' => '0']);
        $sitemap = $this->get('/sitemap.xml')->body;
        $this->assertMatchesRegularExpression('#<loc>https://example.test/delivery-areas.html</loc><lastmod>\d{4}-\d{2}-\d{2}</lastmod>#', $sitemap);
        $this->assertStringNotContainsString('hidden-one', $sitemap);
        foreach (['/admin/seo', '/admin/schema'] as $list) {
            $body = $this->get($list)->body;
            $this->assertStringContainsString('/delivery-areas.html', $body, $list);
            $this->assertStringNotContainsString('hidden-one', $body, $list);
        }
        $this->assertSame(200, $this->get('/admin/seo/edit', ['path' => '/delivery-areas.html'])->status);
        $this->assertStringContainsString('Pages</a>', $this->get('/admin')->body);
        $this->post('/admin/seo/edit', ['path' => '/delivery-areas.html', 'title' => 'Delivery areas in Doha, Qatar | oslopack', 'noindex' => '1']);
        $this->assertStringNotContainsString('delivery-areas', $this->get('/sitemap.xml')->body);
        $this->assertStringContainsString('<meta name="robots" content="noindex,follow">', $this->get('/delivery-areas.html')->body);
        $types = static function (string $html): array {
            preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);
            return array_map(static fn ($j) => json_decode($j, true)['@type'], $m[1]);
        };
        $this->assertSame(['BreadcrumbList'], $types($this->get('/delivery-areas.html')->body));
    }

    public function test_the_list_tabs_search_and_counts(): void
    {
        $this->actingAsAdmin();
        $this->create(['title' => 'Alpha page']);
        $this->create(['title' => 'Beta page', 'published' => '0']);
        $this->create(['title' => 'Gamma page']);
        $this->post('/admin/pages/' . $this->page('gamma-page')['id'] . '/trash');
        $all = $this->get('/admin/pages')->body;
        foreach (['All (2)', 'Published (1)', 'Drafts (1)', 'Trash (1)'] as $tab) {
            $this->assertStringContainsString($tab, $all, $tab);
        }
        $this->assertStringContainsString('Alpha page', $all);
        $this->assertStringContainsString('Beta page', $all);
        $this->assertStringNotContainsString('Gamma page', $all);
        $this->assertStringContainsString('Built-in pages', $all);
        $drafts = $this->get('/admin/pages', ['status' => 'draft'])->body;
        $this->assertStringContainsString('Beta page', $drafts);
        $this->assertStringNotContainsString('Alpha page', $drafts);
        $this->assertStringNotContainsString('Built-in pages', $drafts);
        $this->assertStringContainsString('Alpha page', $this->get('/admin/pages', ['q' => 'alpha'])->body);
        $this->assertSame(200, $this->get('/admin/pages', ['status' => 'x', 'page' => '99', 'q' => '%_'])->status);
    }

    public function test_the_empty_state_and_the_readiness_checklist(): void
    {
        $this->actingAsAdmin();
        $this->assertStringContainsString('No pages of your own yet', $this->get('/admin/pages')->body);
        $form = $this->get('/admin/pages/new')->body;
        $this->assertStringContainsString('Search readiness 2/8', $form);   // the default preview image and "may be shown in search" already pass
        $this->assertStringContainsString('The page has at least 150 words (now 0)', $form);
        $words = implode(' ', array_fill(0, 160, 'word'));
        $this->create(['title' => 'Delivery areas in Doha for Qatar kitchens', 'content' => "## Heading\n\n$words [link](/products.html)", 'meta_description' => str_repeat('Delivery across Doha, Qatar. ', 5)]);
        $id = (int) $this->page('delivery-areas-in-doha-for-qatar-kitchens')['id'];
        $this->assertStringContainsString('Search readiness 8/8', $this->get("/admin/pages/$id")->body);
    }

    public function test_a_new_page_can_be_linked_from_a_menu(): void
    {
        $this->actingAsAdmin();
        $this->create();
        $this->post('/admin/menus', ['menu' => 'main', 'label' => ['Delivery'], 'url' => ['/delivery-areas.html'], 'level' => ['0']]);
        $this->assertStringContainsString('<a href="/delivery-areas.html">Delivery</a></nav>', $this->get('/')->body);
    }

    public function test_the_new_page_screens_need_a_signed_in_admin_and_are_logged(): void
    {
        $this->assertSame(302, $this->get('/admin/pages/new')->status);
        $this->assertSame(302, $this->create()->status);
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM site_pages'));
        $this->actingAsAdmin();
        $this->create();
        $id = (int) $this->page('delivery-areas')['id'];
        $this->post("/admin/pages/$id", ['title' => 'Delivery areas', 'slug' => 'delivery-areas', 'content' => 'x', 'published' => '1']);
        $this->post("/admin/pages/$id/trash");
        $rows = $this->db->query('SELECT action, subject, details FROM activity_log ORDER BY id')->fetchAll(\PDO::FETCH_NUM);
        $this->assertSame([['Create', 'page', 'Delivery areas'], ['Update', 'page', 'Delivery areas'], ['Trash', 'page', "#$id"]], $rows);
    }

    // ---- built-in pages ---------------------------------------------------

    public function test_the_list_links_every_built_in_page_to_its_editor(): void
    {
        $this->actingAsAdmin();
        $body = $this->get('/admin/pages')->body;
        foreach (['/index.html', '/about.html', '/contact.html', '/faqs.html', '/industries.html', '/terms.html'] as $path) {
            $this->assertStringContainsString('/admin/page-content?path=' . rawurlencode($path), $body, $path);
            $this->assertSame(200, $this->get('/admin/page-content', ['path' => $path])->status, $path);
        }
        $this->assertSame(404, $this->get('/admin/page-content', ['path' => '/nope.html'])->status);
        $this->assertSame(404, $this->get('/admin/page-content')->status);
    }

    public function test_intro_and_extra_text_are_added_to_an_existing_page_in_the_right_places(): void
    {
        $this->actingAsAdmin();
        $before = $this->get('/about.html')->body;
        $this->assertStringNotContainsString('ps-intro', $before);
        $this->assertStringNotContainsString('page-sections.css', $before);
        $r = $this->post('/admin/page-content', ['path' => '/about.html', 'intro' => "## Welcome\n\nIntro text with a [link](/contact.html).", 'extra' => "- First point\n- Second point", 'title' => '', 'description' => '', 'image' => '']);
        $this->assertSame([303, '/admin/pages'], [$r->status, $r->headers['Location']]);
        $page = $this->get('/about.html')->body;
        $this->assertStringContainsString('<link rel="stylesheet" href="/assets/css/page-sections.css">', $page);
        $this->assertStringContainsString('<section class="ps ps-intro"><div class="ps-body"><h2>Welcome</h2>', $page);
        $this->assertStringContainsString('<a href="/contact.html">link</a>', $page);
        $this->assertStringContainsString('<section class="ps ps-extra"><div class="ps-body"><ul><li>First point</li><li>Second point</li></ul></div></section></main>', $page);
        // the intro is the first thing inside main, and the designed page is still all there
        $this->assertSame(strpos($page, '<main id="main">') + strlen('<main id="main">'), strpos($page, '<section class="ps ps-intro">'));
        $this->assertStringContainsString(substr($before, strpos($before, '<main id="main">') + 16, 300), $page);
        // other pages are not touched
        $this->assertStringNotContainsString('ps-intro', $this->get('/contact.html')->body);
    }

    public function test_the_home_page_has_no_main_tag_and_still_gets_its_text(): void
    {
        $this->actingAsAdmin();
        $this->post('/admin/page-content', ['path' => '/index.html', 'intro' => 'Top of home', 'extra' => 'Bottom of home', 'title' => '', 'description' => '', 'image' => '']);
        $home = $this->get('/')->body;
        $this->assertStringContainsString('Top of home', $home);
        $this->assertStringContainsString('Bottom of home', $home);
        $this->assertLessThan(strpos($home, 'Bottom of home'), strpos($home, 'Top of home'));
        // both addresses of the home page show the same text
        $this->assertStringContainsString('Top of home', $this->get('/index.html')->body);
    }

    public function test_saving_search_settings_with_the_text_and_clearing_everything_removes_the_rows(): void
    {
        $this->actingAsAdmin();
        $this->post('/admin/page-content', ['path' => '/about.html', 'intro' => 'Intro', 'extra' => '', 'title' => 'About Oslopack in Doha, Qatar | wholesale', 'description' => 'About text', 'image' => '/assets/img/cup.jpg', 'noindex' => '1']);
        $page = $this->get('/about.html')->body;
        $this->assertStringContainsString('<title>About Oslopack in Doha, Qatar | wholesale</title>', $page);
        $this->assertStringContainsString('<meta name="robots" content="noindex,follow">', $page);
        $form = $this->get('/admin/page-content', ['path' => '/about.html'])->body;
        $this->assertStringContainsString('Intro</textarea>', $form);
        $this->assertStringContainsString('value="/assets/img/cup.jpg"', $form);
        $this->assertStringContainsString(' checked>', $form);
        $this->assertStringContainsString('Text added', $this->get('/admin/pages')->body);
        $this->post('/admin/page-content', ['path' => '/about.html', 'intro' => '  ', 'extra' => '', 'title' => '', 'description' => '', 'image' => '']);
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM page_content'));
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM seo_meta'));
        $this->assertStringNotContainsString('ps-intro', $this->get('/about.html')->body);
    }

    public function test_page_text_is_checked_and_typed_values_stay(): void
    {
        $this->actingAsAdmin();
        foreach ([['intro' => str_repeat('a', 20001)], ['extra' => str_repeat('a', 20001)], ['title' => str_repeat('a', 71)], ['description' => str_repeat('a', 301)], ['image' => 'javascript:alert(1)'], ['image' => '//evil.test/x.png']] as $bad) {
            $r = $this->post('/admin/page-content', $bad + ['path' => '/about.html', 'intro' => '', 'extra' => '', 'title' => '', 'description' => '', 'image' => '']);
            $this->assertSame(422, $r->status, json_encode(array_map(fn ($v) => substr((string) $v, 0, 15), $bad)));
        }
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM page_content'));
        $page = $this->post('/admin/page-content', ['path' => '/about.html', 'intro' => 'Typed intro stays', 'extra' => '', 'title' => str_repeat('a', 71), 'description' => '', 'image' => ''])->body;
        $this->assertStringContainsString('Typed intro stays', $page);
        $this->assertSame(404, $this->post('/admin/page-content', ['path' => '/nope.html', 'intro' => 'x'])->status);
    }

    public function test_nothing_typed_can_run_as_html_or_script(): void
    {
        $this->actingAsAdmin();
        $evil = "<script>alert(1)</script>\n\n<img src=x onerror=alert(1)>\n\n[click](javascript:alert(1))\n\n[data](data:text/html,x)\n\n![pic](https://evil.test/x.png)\n\n![up](/uploads/../../etc/passwd)\n\n[ok](https://example.org/a?b=1&c=2)\n\n**bold <b>x</b>** and *it*";
        $this->post('/admin/page-content', ['path' => '/about.html', 'intro' => $evil, 'extra' => '', 'title' => '', 'description' => '', 'image' => '']);
        $this->create(['title' => 'Evil', 'content' => $evil]);
        foreach (['/about.html', '/evil.html'] as $path) {
            $page = $this->get($path)->body;
            $this->assertStringNotContainsString('<script>alert(1)', $page, $path);
            $this->assertStringNotContainsString('<img src=x', $page, $path);
            $this->assertStringNotContainsString('href="javascript', $page, $path);
            $this->assertStringNotContainsString('href="data:', $page, $path);
            $this->assertStringNotContainsString('src="https://evil.test', $page, $path);
            $this->assertStringNotContainsString('/etc/passwd', str_replace('![up](/uploads/../../etc/passwd)', '', $page), $path);
            $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $page, $path);
            $this->assertStringContainsString('<a href="https://example.org/a?b=1&amp;c=2" rel="noopener">ok</a>', $page, $path);
            $this->assertStringContainsString('<strong>bold &lt;b&gt;x&lt;/b&gt;</strong>', $page, $path);
            $this->assertStringContainsString('<em>it</em>', $page, $path);
        }
    }

    public function test_generated_tags_are_never_scanned_again(): void
    {
        $cases = [
            '![alt **bold** [x](https://evil.test/)](/uploads/media/a.webp)',
            '![a](/uploads/media/**b**.webp)',
            '[a **b** [c](https://evil.test/)](https://example.org/**x**)',
            '[x](https://example.org/"onmouseover="alert(1))',
            '![x" onerror="alert(1)](/uploads/media/a.webp)',
            '[*a*](https://example.org/a_*b*_c)',
        ];
        foreach ($cases as $case) {
            $html = Content::html($case);
            // every tag in the output is one the renderer meant to write, with only the attributes it meant to write
            preg_match_all('#<(/?)([a-z0-9]+)([^>]*)>#i', $html, $tags, PREG_SET_ORDER);
            foreach ($tags as $tag) {
                $this->assertContains($tag[2], ['p', 'a', 'img', 'strong', 'em', 'br'], $case . ' => ' . $html);
                if ($tag[3] !== '') {
                    $this->assertMatchesRegularExpression('#^( (href|src|alt|loading|rel|class)="[^"<>]*")+$#', $tag[3], $case . ' => ' . $html);
                }
            }
        }
    }

    public function test_the_text_renderer(): void
    {
        $this->assertSame('', Content::html(''));
        $this->assertSame('<p>One<br>two</p>' . "\n" . '<p>Three</p>', Content::html("One\ntwo\n\nThree"));
        $this->assertSame('<ol><li>a</li><li>b</li></ol>', Content::html("1. a\n2) b"));
        $this->assertSame('<ul><li>a</li><li>b</li></ul>', Content::html("- a\n* b"));
        $this->assertSame('<h3>Small</h3>', Content::html('### Small'));
        $this->assertSame('<h2>Big</h2>' . "\n" . '<p>text</p>', Content::html("## Big\n\ntext"));
        $this->assertSame('<h2>Head</h2>' . "\n" . '<ul><li>x</li></ul>', Content::html("## Head\n- x"));
        $this->assertSame('<p class="figure"><img src="/uploads/media/a.webp" alt="A &quot;pic&quot;" loading="lazy"></p>', Content::html('![A "pic"](/uploads/media/a.webp)'));
        $this->assertSame('<p>2 * 3 * 4</p>', Content::html('2 * 3 * 4'));
        $this->assertSame('<p><a href="#top">up</a> <a href="mailto:a@b.test">mail</a> <a href="tel:+97444328420">call</a></p>', Content::html('[up](#top) [mail](mailto:a@b.test) [call](tel:+97444328420)'));
        $this->assertSame('Short text', Content::excerpt("## Short\n\n**text**"));
        $this->assertSame(160, mb_strlen(Content::excerpt(str_repeat('word ', 100))));
        $this->assertSame('Link text and', Content::excerpt('[Link text](/x) and ![pic](/uploads/a.webp)'));
    }

    public function test_the_built_in_editor_needs_a_signed_in_admin_and_is_logged(): void
    {
        $this->assertSame(302, $this->get('/admin/page-content', ['path' => '/about.html'])->status);
        $this->assertSame(302, $this->post('/admin/page-content', ['path' => '/about.html', 'intro' => 'x'])->status);
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM page_content'));
        $this->actingAsAdmin();
        $this->post('/admin/page-content', ['path' => '/about.html', 'intro' => 'x', 'extra' => '', 'title' => '', 'description' => '', 'image' => '']);
        $row = $this->db->query('SELECT action, subject, details FROM activity_log')->fetch(\PDO::FETCH_NUM);
        $this->assertSame(['Update', 'page content', '/about.html'], $row);
    }

    public function test_a_built_in_address_still_wins_over_a_page_of_your_own(): void
    {
        $this->actingAsAdmin();
        // the address is refused, and even if a row existed the built-in page would be served
        $this->db->exec("INSERT INTO site_pages (slug, title, content, published) VALUES ('about', 'Fake about', 'FAKE', 1)");
        $page = $this->get('/about.html')->body;
        $this->assertStringNotContainsString('FAKE', $page);
        $this->assertStringContainsString('About us', $page);
    }

    public function test_existing_pages_without_text_are_unchanged_byte_for_byte(): void
    {
        $a = $this->get('/about.html')->body;
        $this->actingAsAdmin();
        $this->post('/admin/page-content', ['path' => '/about.html', 'intro' => 'x', 'extra' => '', 'title' => '', 'description' => '', 'image' => '']);
        $this->post('/admin/page-content', ['path' => '/about.html', 'intro' => '', 'extra' => '', 'title' => '', 'description' => '', 'image' => '']);
        $b = $this->get('/about.html')->body;
        $strip = static fn (string $s): string => preg_replace('/name="(form-stamp|csrf-token)" content="[^"]*"/', '', $s);
        $this->assertSame($strip($a), $strip($b));
    }
}
