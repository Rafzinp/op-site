<?php
namespace Oslo\Tests;

use Oslo\Data\Products;

final class ProductsAdminTest extends TestCase
{
    private function fields(array $over = []): array
    {
        return $over + ['name' => 'Paper cup', 'category_id' => '', 'material_id' => '', 'badge' => '', 'sizes' => "4 oz\n8 oz", 'price' => '165', 'sku' => '',
            'short_description' => '', 'pack_quantity' => '1000', 'options' => '', 'specs' => '', 'published' => '1'];
    }

    private function create(array $over = [], array $files = [])
    {
        return $this->post('/admin/products/new', $this->fields($over), $files + ['image' => $this->upload('cup.png', $this->png())]);
    }

    private function find(string $slug): array
    {
        $id = (int) $this->db->query('SELECT id FROM products WHERE slug = ' . $this->db->quote($slug))->fetchColumn();
        return (new Products($this->db))->find($id);
    }

    public function test_the_new_fields_are_saved_and_shown_on_the_public_page(): void
    {
        $this->actingAsAdmin();
        $r = $this->create([
            'name' => 'Kraft lunch box', 'subtitle' => 'Leak-resistant and compostable', 'brand' => 'Oslo Fresh', 'about_note' => 'Sold by the carton only.',
            'highlights' => "Microwave safe\nFSC paper", 'description' => "First paragraph.\n\nSecond paragraph with <b>tags</b>.",
            'faqs' => "Is it compostable?\nYes, in industrial composting.\n\nCan I print on it?\nYes, from 5,000 pieces.",
            'show_latest' => '1', 'sku' => 'KLB-1',
        ]);
        $this->assertSame(303, $r->status);
        $p = $this->find('kraft-lunch-box');
        $this->assertSame(['Oslo Fresh', 'Leak-resistant and compostable', 1], [$p['brand'], $p['subtitle'], (int) $p['show_latest']]);
        $this->assertSame(['Microwave safe', 'FSC paper'], $p['highlights']);
        $this->assertSame([['question' => 'Is it compostable?', 'answer' => 'Yes, in industrial composting.'], ['question' => 'Can I print on it?', 'answer' => 'Yes, from 5,000 pieces.']], $p['faqs']);

        $page = $this->get('/product/kraft-lunch-box')->body;
        foreach (['Leak-resistant and compostable', 'Brand Oslo Fresh', 'Sold by the carton only.', '<li>Microwave safe</li>', '<p>First paragraph.</p>', 'Is it compostable?', 'Yes, from 5,000 pieces.'] as $text) {
            $this->assertStringContainsString($text, $page, $text);
        }
        $this->assertStringContainsString('&lt;b&gt;tags&lt;/b&gt;', $page);
        $this->assertStringNotContainsString('<b>tags</b>', $page);
    }

    public function test_faqs_feed_the_faq_schema_and_the_switch_turns_it_off(): void
    {
        $this->actingAsAdmin();
        $this->create(['name' => 'Cup', 'faqs' => "One?\nUno.\n\nTwo?\nDos."]);
        $types = static function (string $html): array {
            preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);
            return array_map(static fn ($j) => json_decode($j, true), $m[1]);
        };
        $blocks = $types($this->get('/product/cup')->body);
        $this->assertSame(['BreadcrumbList', 'Product', 'FAQPage'], array_column($blocks, '@type'));
        $this->assertSame('One?', $blocks[2]['mainEntity'][0]['name']);
        $this->assertSame('Dos.', $blocks[2]['mainEntity'][1]['acceptedAnswer']['text']);
        $this->post('/admin/schema/settings', ['schema_organization' => '1', 'schema_website' => '1', 'schema_breadcrumbs' => '1', 'schema_product' => '1', 'schema_legal_name' => '', 'schema_founded' => '', 'schema_logo' => '', 'schema_profiles' => '']);
        $this->assertSame(['BreadcrumbList', 'Product'], array_column($types($this->get('/product/cup')->body), '@type'));
    }

    public function test_bad_new_field_values_are_refused_and_nothing_is_saved(): void
    {
        $this->actingAsAdmin();
        $bad = [
            ['subtitle' => str_repeat('a', 161)], ['brand' => str_repeat('a', 81)], ['about_note' => str_repeat('a', 301)], ['meta_title' => str_repeat('a', 71)],
            ['highlights' => str_repeat('a', 161)], ['faqs' => "Only a question?"], ['slug' => 'Bad Slug'], ['slug' => '-x'], ['slug' => 'a--b'], ['slug' => str_repeat('a', 81)],
        ];
        foreach ($bad as $over) {
            $this->assertSame(422, $this->create($over)->status, json_encode($over));
        }
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM products'));
        $page = $this->create(['faqs' => 'Only a question?', 'subtitle' => 'Typed text stays'])->body;
        $this->assertStringContainsString('Typed text stays', $page);
        $this->assertStringContainsString('Only a question?', $page);
    }

    public function test_the_address_can_be_edited_and_the_old_one_redirects(): void
    {
        $this->actingAsAdmin();
        $this->create(['name' => 'Old name']);
        $id = $this->count_('SELECT id FROM products');
        $this->post('/admin/seo/edit', ['path' => '/product/old-name', 'title' => 'Custom search title']);
        $r = $this->post("/admin/products/$id", $this->fields(['name' => 'Old name', 'slug' => 'new-address', 'meta_title' => 'Custom search title']));
        $this->assertSame(303, $r->status);
        $this->assertSame(200, $this->get('/product/new-address')->status);
        $old = $this->get('/product/old-name');
        $this->assertSame([301, '/product/new-address'], [$old->status, $old->headers['Location']]);
        $this->assertSame('/product/new-address', $this->db->query("SELECT to_url FROM redirects WHERE from_path = '/product/old-name'")->fetchColumn());
        $this->assertStringContainsString('<title>Custom search title</title>', $this->get('/product/new-address')->body);
        // going back removes the redirect that would otherwise point at itself
        $this->post("/admin/products/$id", $this->fields(['name' => 'Old name', 'slug' => 'old-name', 'meta_title' => 'Custom search title']));
        $this->assertSame(200, $this->get('/product/old-name')->status);
        $this->assertSame('/product/old-name', $this->db->query("SELECT to_url FROM redirects WHERE from_path = '/product/new-address'")->fetchColumn());
        $this->assertSame(0, $this->count_("SELECT COUNT(*) FROM redirects WHERE from_path = '/product/old-name'"));
    }

    public function test_an_address_must_be_free(): void
    {
        $this->actingAsAdmin();
        $this->create(['name' => 'First']);
        $this->create(['name' => 'Second']);
        $second = $this->count_("SELECT id FROM products WHERE slug = 'second'");
        $this->assertSame(422, $this->post("/admin/products/$second", $this->fields(['name' => 'Second', 'slug' => 'first']))->status);
        $this->assertSame(303, $this->post("/admin/products/$second", $this->fields(['name' => 'Second', 'slug' => 'second']))->status);
        $this->assertSame(303, $this->create(['name' => 'Third', 'slug' => 'my-third'])->status);
        $this->assertSame(200, $this->get('/product/my-third')->status);
    }

    public function test_a_search_title_and_description_are_saved_for_the_product(): void
    {
        $this->actingAsAdmin();
        $this->create(['name' => 'Cup', 'meta_title' => 'Paper cups in Doha', 'meta_description' => 'Wholesale paper cups.']);
        $html = $this->get('/product/cup')->body;
        $this->assertStringContainsString('<title>Paper cups in Doha</title>', $html);
        $this->assertStringContainsString('<meta name="description" content="Wholesale paper cups.">', $html);
        $id = $this->count_('SELECT id FROM products');
        $form = $this->get("/admin/products/$id")->body;
        $this->assertStringContainsString('value="Paper cups in Doha"', $form);
        $this->assertStringContainsString('Search readiness', $form);
        $this->post("/admin/products/$id", $this->fields(['name' => 'Cup', 'meta_title' => '', 'meta_description' => '']));
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM seo_meta'));
    }

    public function test_the_product_checklist_has_ten_checks_that_react_to_the_content(): void
    {
        $this->actingAsAdmin();
        $empty = $this->get('/admin/products/new')->body;
        $this->assertStringContainsString('Search readiness 1/10', $empty);   // only "search engines may show it" passes on an empty form
        $this->assertStringContainsString('At least 3 questions and answers (now 0)', $empty);
        $words = implode(' ', array_fill(0, 45, 'word'));
        $this->create(['name' => 'Paper cups for Doha cafés', 'brand' => 'Oslo', 'category_id' => (string) $this->lookup('categories', 'Paper cups'), 'short_description' => $words . ' Qatar',
            'specs' => "A: 1\nB: 2\nC: 3", 'faqs' => "Q1?\nA1\n\nQ2?\nA2\n\nQ3?\nA3", 'meta_title' => 'Paper cups for cafés in Doha, Qatar | oslopack', 'meta_description' => str_repeat('Cups for Doha cafés. ', 7)]);
        $id = $this->count_('SELECT id FROM products');
        $this->assertStringContainsString('Search readiness 10/10', $this->get("/admin/products/$id")->body);
    }

    public function test_the_list_has_status_tabs_with_counts_search_and_a_category_filter(): void
    {
        $this->actingAsAdmin();
        $cups = $this->lookup('categories', 'Paper cups');
        $this->makeProduct('Alpha cup', ['category_id' => $cups, 'sku' => 'A-1']);
        $this->makeProduct('Beta box', ['published' => 0]);
        $trashed = $this->makeProduct('Gamma bag');
        (new Products($this->db))->trash([$trashed]);
        $all = $this->get('/admin/products')->body;
        foreach (['All (2)', 'Published (1)', 'Drafts (1)', 'Trash (1)'] as $tab) {
            $this->assertStringContainsString($tab, $all, $tab);
        }
        $this->assertStringContainsString('Alpha cup', $all);
        $this->assertStringContainsString('Beta box', $all);
        $this->assertStringNotContainsString('Gamma bag', $all);
        $this->assertStringContainsString('Gamma bag', $this->get('/admin/products', ['status' => 'trash'])->body);
        $draft = $this->get('/admin/products', ['status' => 'draft'])->body;
        $this->assertStringContainsString('Beta box', $draft);
        $this->assertStringNotContainsString('Alpha cup', $draft);
        $this->assertStringContainsString('Alpha cup', $this->get('/admin/products', ['q' => 'A-1'])->body);
        $this->assertStringNotContainsString('Beta box', $this->get('/admin/products', ['q' => 'A-1'])->body);
        $byCategory = $this->get('/admin/products', ['category' => (string) $cups])->body;
        $this->assertStringContainsString('Alpha cup', $byCategory);
        $this->assertStringNotContainsString('Beta box', $byCategory);
        $this->assertSame(200, $this->get('/admin/products', ['status' => 'nonsense', 'page' => '999'])->status);
    }

    public function test_the_list_is_paged(): void
    {
        $this->actingAsAdmin();
        for ($i = 1; $i <= 25; $i++) {
            $this->makeProduct(sprintf('Item %02d', $i));
        }
        $this->db->exec("UPDATE products SET updated_at = TIMESTAMP('2026-01-01 00:00:00') + INTERVAL id MINUTE");
        $first = $this->get('/admin/products')->body;
        $this->assertStringContainsString('1–20 of 25', $first);
        $this->assertStringContainsString('Item 25', $first);
        $this->assertStringNotContainsString('Item 01<', $first);
        $second = $this->get('/admin/products', ['page' => '2'])->body;
        $this->assertStringContainsString('21–25 of 25', $second);
        $this->assertStringContainsString('Item 01', $second);
    }

    public function test_trashed_and_draft_products_are_gone_from_the_whole_site_and_restore_returns_a_draft(): void
    {
        $this->actingAsAdmin();
        $this->makeProduct('Visible cup');
        $id = $this->makeProduct('Doomed cup', ['price_qar' => '55']);
        $this->assertSame(200, $this->get('/product/doomed-cup')->status);
        $this->assertStringContainsString('doomed-cup</loc>', $this->get('/sitemap.xml')->body);
        $this->assertSame(303, $this->post("/admin/products/$id/trash")->status);
        $this->assertSame(404, $this->get('/product/doomed-cup')->status);
        $this->assertStringNotContainsString('doomed-cup', $this->get('/sitemap.xml')->body);
        $this->assertStringNotContainsString('Doomed cup', $this->get('/products.html')->body);
        $this->assertStringNotContainsString('Doomed cup', $this->get('/search.html', ['q' => 'Doomed'])->body);
        $this->assertSame([], json_decode($this->get('/api/products', ['slugs' => 'doomed-cup'])->body, true)['products']);
        $this->assertStringNotContainsString('Doomed cup', $this->get('/')->body);
        $this->assertSame(0, $this->count_("SELECT COUNT(*) FROM products p WHERE p.deleted_at IS NULL AND p.id = $id"));
        $this->assertSame(303, $this->post("/admin/products/$id/restore")->status);
        $this->assertSame(404, $this->get('/product/doomed-cup')->status);
        $this->assertSame(0, $this->count_("SELECT published FROM products WHERE id = $id"));
        $this->post("/admin/products/$id", $this->fields(['name' => 'Doomed cup', 'published' => '1']));
        $this->assertSame(200, $this->get('/product/doomed-cup')->status);
    }

    public function test_trashed_products_vanish_from_related_lists_and_facets(): void
    {
        $this->actingAsAdmin();
        $cups = $this->lookup('categories', 'Paper cups');
        $gone = $this->makeProduct('Related gone', ['category_id' => $cups]);
        $this->makeProduct('Main one', ['related' => [$gone]]);
        $this->assertStringContainsString('Related gone', $this->get('/product/main-one')->body);
        (new Products($this->db))->trash([$gone]);
        $this->assertStringNotContainsString('Related gone', $this->get('/product/main-one')->body);
        $facets = (new Products($this->db))->facets();
        $this->assertSame([], array_values(array_filter($facets['categories'], static fn ($c) => (int) $c['n'] > 0 && $c['name'] === 'Paper cups')));
    }

    public function test_bulk_actions(): void
    {
        $this->actingAsAdmin();
        $a = $this->makeProduct('Bulk A');
        $b = $this->makeProduct('Bulk B');
        $c = $this->makeProduct('Bulk C', ['published' => 0]);
        $bulk = fn (string $action, array $ids, string $status = 'all') => $this->post('/admin/products/bulk', ['action' => $action, 'ids' => array_map('strval', $ids), 'status' => $status]);
        $this->assertSame(303, $bulk('unpublish', [$a, $b])->status);
        $this->assertStringContainsString('2 moved to drafts', $this->session->get('flash'));
        $this->assertSame(0, $this->count_("SELECT COUNT(*) FROM products WHERE published = 1"));
        $bulk('publish', [$a, $c]);
        $this->assertSame(2, $this->count_('SELECT COUNT(*) FROM products WHERE published = 1'));
        $bulk('trash', [$a, $b]);
        $this->assertSame(2, $this->count_('SELECT COUNT(*) FROM products WHERE deleted_at IS NOT NULL'));
        $this->assertStringContainsString('2 moved to the trash', $this->session->get('flash'));
        $bulk('restore', [$a], 'trash');
        $this->assertSame(1, $this->count_('SELECT COUNT(*) FROM products WHERE deleted_at IS NOT NULL'));
        // only products in the trash can be deleted for good
        $bulk('delete', [$a, $b, $c], 'trash');
        $this->assertSame(0, $this->count_("SELECT COUNT(*) FROM products WHERE id = $b"));
        $this->assertSame(1, $this->count_("SELECT COUNT(*) FROM products WHERE id = $a"));
        $this->assertSame(1, $this->count_("SELECT COUNT(*) FROM products WHERE id = $c"));
        $this->assertStringContainsString('1 deleted for good', $this->session->get('flash'));
        $this->bulk_nothing();
    }

    private function bulk_nothing(): void
    {
        $before = $this->count_('SELECT COUNT(*) FROM products');
        $this->post('/admin/products/bulk', ['action' => 'trash']);
        $this->assertStringContainsString('Tick the products', $this->session->get('flash'));
        $this->post('/admin/products/bulk', ['action' => 'explode', 'ids' => ['1']]);
        $this->assertStringContainsString('Choose what to do', $this->session->get('flash'));
        $this->post('/admin/products/bulk', ['action' => 'trash', 'ids' => ['abc', '', '99999']]);
        $this->assertSame($before, $this->count_('SELECT COUNT(*) FROM products'));
    }

    public function test_a_product_used_by_a_quote_cannot_be_deleted_for_good(): void
    {
        $this->actingAsAdmin();
        $id = $this->makeProduct('Quoted cup');
        $this->db->exec("INSERT INTO quote_requests (reference, submission_key, source, name, email, phone, note) VALUES ('OP-1', 'k-1', 'web', 'N', 'n@example.test', '123', '')");
        $quote = (int) $this->db->lastInsertId();
        $this->db->exec("INSERT INTO quote_items (request_id, product_id, name, quantity) VALUES ($quote, $id, 'Quoted cup', 2)");
        $this->post('/admin/products/bulk', ['action' => 'trash', 'ids' => [(string) $id]]);
        $this->post('/admin/products/bulk', ['action' => 'delete', 'ids' => [(string) $id], 'status' => 'trash']);
        $this->assertSame(1, $this->count_("SELECT COUNT(*) FROM products WHERE id = $id"));
        $this->assertStringContainsString('1 kept because a quote request uses them', $this->session->get('flash'));
    }

    public function test_a_copy_is_an_unpublished_draft_with_its_details(): void
    {
        $this->actingAsAdmin();
        $this->create(['name' => 'Original', 'sku' => 'O-1', 'brand' => 'Oslo', 'faqs' => "Q?\nA.", 'highlights' => 'Point', 'specs' => 'Size: 8 oz']);
        $id = $this->count_('SELECT id FROM products');
        $r = $this->post("/admin/products/$id/duplicate");
        $this->assertSame(303, $r->status);
        $copyId = $this->count_('SELECT MAX(id) FROM products');
        $this->assertSame("/admin/products/$copyId", $r->headers['Location']);
        $copy = (new Products($this->db))->find($copyId);
        $this->assertSame(['Copy of Original', 0, 'Oslo', null], [$copy['name'], (int) $copy['published'], $copy['brand'], $copy['sku']]);
        $this->assertSame(['Point'], $copy['highlights']);
        $this->assertCount(1, $copy['faqs']);
        $this->assertSame('copy-of-original', $copy['slug']);
        $this->assertSame(404, $this->get('/product/copy-of-original')->status);
        $this->assertSame(404, $this->post('/admin/products/99999/duplicate')->status);
    }

    public function test_extra_images_can_be_added_and_removed(): void
    {
        $this->actingAsAdmin();
        $this->create(['name' => 'Gallery cup'], ['gallery' => [$this->upload('a.png', $this->png(60, 40)), $this->upload('b.png', $this->png(50, 50))]]);
        $p = $this->find('gallery-cup');
        $this->assertCount(2, $p['gallery']);
        foreach ($p['gallery'] as $path) {
            $this->assertFileExists($this->tmp . '/public' . $path);
        }
        $this->assertSame(2, substr_count($this->get('/product/gallery-cup')->body, 'class="tile" href="/uploads/products/'));
        // keep only the first one
        $this->post('/admin/products/' . $p['id'], $this->fields(['name' => 'Gallery cup']) + ['keep_gallery' => [$p['gallery'][0]]]);
        $this->assertSame([$p['gallery'][0]], $this->find('gallery-cup')['gallery']);
        // a path that is not one of this product's images cannot be added through the form
        $this->post('/admin/products/' . $p['id'], $this->fields(['name' => 'Gallery cup']) + ['keep_gallery' => [$p['gallery'][0], '/uploads/products/other.webp']]);
        $this->assertSame([$p['gallery'][0]], $this->find('gallery-cup')['gallery']);
    }

    public function test_too_many_or_bad_extra_images_are_refused(): void
    {
        $this->actingAsAdmin();
        $files = array_map(fn ($i) => $this->upload("i$i.png", $this->png()), range(1, 9));
        $this->assertSame(422, $this->create(['name' => 'Too many'], ['gallery' => $files])->status);
        $this->assertSame(422, $this->create(['name' => 'Bad file'], ['gallery' => [$this->upload('x.png', 'not an image')]])->status);
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM products'));
    }

    public function test_the_latest_flag_puts_a_product_first_on_the_home_page(): void
    {
        $this->actingAsAdmin();
        $old = $this->makeProduct('Older pinned cup');
        foreach (['Newer one', 'Newer two', 'Newer three', 'Newer four'] as $name) {
            $this->makeProduct($name);
        }
        $this->db->exec("UPDATE products SET created_at = created_at + INTERVAL id MINUTE");
        $this->assertStringNotContainsString('Older pinned cup', $this->get('/')->body);
        $this->post("/admin/products/$old", $this->fields(['name' => 'Older pinned cup', 'show_latest' => '1']));
        $this->assertStringContainsString('Older pinned cup', $this->get('/')->body);
    }

    public function test_export_is_a_safe_csv_without_trashed_products(): void
    {
        $this->actingAsAdmin();
        $this->makeProduct('=cmd|calc', ['sku' => 'X"1']);
        $gone = $this->makeProduct('Trashed one');
        (new Products($this->db))->trash([$gone]);
        $r = $this->get('/admin/products/export');
        $this->assertSame(200, $r->status);
        $this->assertStringStartsWith('text/csv', $r->headers['Content-Type']);
        $this->assertStringContainsString('attachment; filename="products-', $r->headers['Content-Disposition']);
        $this->assertStringStartsWith("\xEF\xBB\xBF\"Name\",\"SKU\"", $r->body);
        $this->assertStringContainsString("\"'=cmd|calc\"", $r->body);
        $this->assertStringContainsString('"X""1"', $r->body);
        $this->assertStringNotContainsString('Trashed one', $r->body);
        $this->assertStringContainsString('https://example.test/product/', $r->body);
    }

    public function test_the_new_screens_need_a_signed_in_admin(): void
    {
        $id = $this->makeProduct('Guarded');
        foreach (['/admin/products/export'] as $path) {
            $this->assertSame(302, $this->get($path)->status, $path);
        }
        foreach (["/admin/products/$id/trash", "/admin/products/$id/restore", "/admin/products/$id/duplicate", '/admin/products/bulk'] as $path) {
            $this->assertSame(302, $this->post($path, ['action' => 'trash', 'ids' => [(string) $id]])->status, $path);
        }
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM products WHERE deleted_at IS NOT NULL'));
        $this->assertSame(1, $this->count_('SELECT COUNT(*) FROM products'));
    }

    public function test_trash_restore_copy_and_bulk_are_in_the_activity_log(): void
    {
        $this->actingAsAdmin();
        $id = $this->makeProduct('Logged');
        $this->post("/admin/products/$id/trash");
        $this->post("/admin/products/$id/restore");
        $this->post("/admin/products/$id/duplicate");
        $this->post('/admin/products/bulk', ['action' => 'publish', 'ids' => [(string) $id]]);
        $rows = $this->db->query('SELECT action, subject, details FROM activity_log ORDER BY id')->fetchAll(\PDO::FETCH_NUM);
        $this->assertSame([['Trash', 'product', "#$id"], ['Restore', 'product', "#$id"], ['Copy', 'product', "#$id"], ['Bulk change', 'products', 'Publish 1 product(s)']], $rows);
    }
}
