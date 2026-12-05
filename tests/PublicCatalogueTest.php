<?php
namespace Oslo\Tests;

use Oslo\Data\Products;
use Oslo\Import\CatalogueImporter;
use Oslo\Uploads\ImageStore;

final class PublicCatalogueTest extends TestCase
{
    private const SLUG = 'hot-cup-lids-black';

    private function seedHotLids(array $over = []): int
    {
        $category = $this->lookup('categories', 'Paper cups');
        return $this->makeProduct('Hot cup lids, black', $over + ['price_qar' => '71', 'category_id' => $category, 'sizes' => ['8 oz']]);
    }

    private function surfaces(): array
    {
        return [
            'home' => $this->get('/')->body,
            'products' => $this->get('/products.html')->body,
            'search' => $this->get('/search.html', ['q' => 'lids'])->body,
            'product' => $this->get('/product/' . self::SLUG)->body,
            'cafes' => $this->get('/industries/cafes.html')->body,
        ];
    }

    public function test_one_price_edit_shows_everywhere(): void
    {
        $id = $this->seedHotLids();
        foreach ($this->surfaces() as $name => $body) {
            $this->assertStringContainsString('QAR 71', $body, $name);
        }
        $this->db->exec("UPDATE products SET price_qar = 82.50 WHERE id = $id");
        foreach ($this->surfaces() as $name => $body) {
            $this->assertStringContainsString('QAR 82.50', $body, $name);
            $this->assertStringNotContainsString('QAR 71', $body, $name);
        }
        $api = json_decode($this->get('/api/products', ['slugs' => self::SLUG])->body, true);
        $this->assertSame(82.5, $api['products'][0]['price']);
    }

    public function test_hidden_product_is_absent_everywhere(): void
    {
        $this->seedHotLids(['published' => 0]);
        $this->assertSame(404, $this->get('/product/' . self::SLUG)->status);
        foreach (['/', '/products.html', '/industries/cafes.html'] as $path) {
            $this->assertStringNotContainsString('Hot cup lids, black</h4>', $this->get($path)->body, $path);
        }
        $this->assertSame([], json_decode($this->get('/api/products', ['slugs' => self::SLUG . ',nope'])->body, true)['products']);
    }

    public function test_filters_and_sort_survive_load_more(): void
    {
        $material = $this->lookup('materials', 'PET');
        for ($i = 0; $i < 14; $i++) {
            $this->makeProduct("Cup $i", ['material_id' => $material]);
        }
        $body = $this->get('/products.html', ['material' => [(string) $material], 'sort' => 'price_asc'])->body;
        $this->assertMatchesRegularExpression('#href="/products\.html\?[^"]*sort=price_asc[^"]*page=2#', $body);
        $this->assertMatchesRegularExpression('#href="/products\.html\?[^"]*material%5B0%5D=' . $material . '#', $body);
        $this->assertSame(14, substr_count($this->get('/products.html', ['page' => '2'])->body, 'class="pd"'));
    }

    public function test_empty_results_and_empty_filter_groups(): void
    {
        $this->seedHotLids();
        $body = $this->get('/products.html', ['q' => 'zzzz'])->body;
        $this->assertStringContainsString('No products match', $body);
        $this->assertStringNotContainsString('<legend>Material</legend>', $body);
        $this->assertStringContainsString('<legend>Category</legend>', $body);
    }

    public function test_product_page_has_no_rating_and_unpriced_says_so(): void
    {
        $this->seedHotLids(['price_qar' => null]);
        $body = $this->get('/product/' . self::SLUG)->body;
        $this->assertStringContainsString('Price on request', $body);
        foreach (['★', 'reviews ·', '>4.8<', '126 reviews'] as $banned) {
            $this->assertStringNotContainsString($banned, $body);
        }
    }

    public function test_names_are_escaped_in_html_and_attributes(): void
    {
        $this->makeProduct('x"><script>alert(1)</script>', ['slug' => 'bad']);
        foreach (['/', '/products.html', '/product/bad', '/search.html'] as $path) {
            $this->assertStringNotContainsString('<script>alert(1)', $this->get($path)->body, $path);
        }
    }

    public function test_search_page_keeps_the_typed_text_escaped(): void
    {
        $body = $this->get('/search.html', ['q' => '"><img src=x onerror=1>'])->body;
        $this->assertStringNotContainsString('<img src=x', $body);
    }

    public function test_old_product_address_redirects(): void
    {
        $r = $this->get('/product.html');
        $this->assertSame([301, '/products.html'], [$r->status, $r->headers['Location']]);
    }

    public function test_no_template_hard_codes_a_price(): void
    {
        foreach (glob(__DIR__ . '/../templates/site/*.php') as $file) {
            $this->assertDoesNotMatchRegularExpression('/QAR\s*(<[^>]+>\s*)*\d/', file_get_contents($file), basename($file));
        }
    }

    public function test_every_template_slug_exists_after_import(): void
    {
        $importer = new CatalogueImporter($this->db, new ImageStore($this->tmp . '/public'));
        $scan = $importer->scan(__DIR__ . '/../backup/static-v1');
        $used = [];
        foreach (glob(__DIR__ . '/../templates/site/*.php') as $file) {
            preg_match_all("/'slugs' => \[([^\]]+)\]/", file_get_contents($file), $lists);
            foreach ($lists[1] as $list) {
                preg_match_all("/'([a-z0-9-]+)'/", $list, $m);
                array_push($used, ...$m[1]);
            }
        }
        $this->assertNotEmpty($used);
        $this->assertSame([], array_values(array_diff(array_unique($used), array_keys($scan['products']))));
    }
}
