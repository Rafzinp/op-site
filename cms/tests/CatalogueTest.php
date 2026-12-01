<?php
namespace Oslo\Tests;

use Oslo\Data\Categories;
use Oslo\Data\ProductQuery;
use Oslo\Data\Products;
use PHPUnit\Framework\Attributes\DataProvider;

final class CatalogueTest extends TestCase
{
    private function names(ProductQuery $q): array
    {
        return array_column((new Products($this->db))->search($q)['items'], 'name');
    }

    public function test_every_word_must_match_name_sku_category_material_or_size(): void
    {
        $cups = $this->lookup('categories', 'Paper cups');
        $kraft = $this->lookup('materials', 'Kraft board');
        $this->makeProduct('Ripple wall', ['category_id' => $cups, 'material_id' => $kraft, 'sku' => 'OP-RC-008', 'sizes' => ['8 oz', '12 oz']]);
        $this->makeProduct('Lunch box');
        foreach (['ripple', 'rc-008', 'paper cups', 'kraft', '12 oz', 'ripple kraft 8'] as $q) {
            $this->assertSame(['Ripple wall'], $this->names(new ProductQuery(q: $q)), $q);
        }
        $this->assertSame([], $this->names(new ProductQuery(q: 'ripple lunch')));
    }

    public function test_hidden_products_never_appear(): void
    {
        $this->makeProduct('Secret cup', ['published' => 0]);
        $p = new Products($this->db);
        $this->assertSame(0, $p->search(new ProductQuery())['total']);
        $this->assertNull($p->findPublished('secret-cup'));
        $this->assertSame([], $p->bySlugs(['secret-cup']));
    }

    public function test_filters_combine(): void
    {
        $cups = $this->lookup('categories', 'Paper cups');
        $paper = $this->lookup('materials', 'Paper');
        $pet = $this->lookup('materials', 'PET');
        $eco = $this->lookup('types', 'Compostable');
        $this->makeProduct('A', ['category_id' => $cups, 'material_id' => $paper, 'types' => [$eco]]);
        $this->makeProduct('B', ['category_id' => $cups, 'material_id' => $pet]);
        $this->makeProduct('C', ['material_id' => $paper, 'types' => [$eco]]);
        $this->assertEqualsCanonicalizing(['A', 'B'], $this->names(new ProductQuery(category: 'paper-cups', materials: [$paper, $pet])));
        $this->assertSame(['A'], $this->names(new ProductQuery(category: 'paper-cups', types: [$eco])));
    }

    public function test_price_sorts_put_unpriced_last_and_latest_is_newest_first(): void
    {
        $this->makeProduct('mid', ['price_qar' => '50']);
        $this->makeProduct('ask', ['price_qar' => null]);
        $this->makeProduct('low', ['price_qar' => '10']);
        $this->assertSame(['low', 'mid', 'ask'], $this->names(new ProductQuery(sort: 'price_asc')));
        $this->assertSame(['mid', 'low', 'ask'], $this->names(new ProductQuery(sort: 'price_desc')));
        $this->assertSame(['low', 'ask', 'mid'], $this->names(new ProductQuery()));
    }

    public function test_pages_are_cumulative(): void
    {
        for ($i = 1; $i <= 15; $i++) {
            $this->makeProduct("P$i");
        }
        $p = new Products($this->db);
        $one = $p->search(new ProductQuery());
        $this->assertSame([12, 15, true], [count($one['items']), $one['total'], $one['hasMore']]);
        $two = $p->search(new ProductQuery(page: 2));
        $this->assertSame([15, false], [count($two['items']), $two['hasMore']]);
    }

    public function test_bad_input_falls_back_to_defaults(): void
    {
        $q = ProductQuery::fromArray(['q' => ['x'], 'sort' => 'id; DROP TABLE products', 'page' => '-3', 'material' => 'abc', 'type' => ['1', 'x']]);
        $this->assertSame(['', 'latest', 1, [], [1]], [$q->q, $q->sort, $q->page, $q->materials, $q->types]);
        $this->assertSame(100, ProductQuery::fromArray(['page' => '999999999999'])->page);
    }

    public function test_duplicate_names_get_numbered_slugs_and_details_round_trip(): void
    {
        $other = $this->makeProduct('Lid');
        $this->makeProduct('Kraft Box (KDB)');
        $this->makeProduct('Kraft Box (KDB)', ['options' => ['No lid'], 'specs' => [['Capacity', '8 oz']], 'related' => [$other]]);
        $p = (new Products($this->db))->findPublished('kraft-box-kdb-2');
        $this->assertSame(['No lid'], $p['options']);
        $this->assertSame([['label' => 'Capacity', 'value' => '8 oz']], $p['specs']);
        $this->assertSame(['Lid'], array_column($p['related'], 'name'));
    }

    public function test_category_in_use_cannot_be_deleted(): void
    {
        $c = $this->lookup('categories', 'Cups');
        $this->makeProduct('A', ['category_id' => $c]);
        $this->expectException(\DomainException::class);
        (new Categories($this->db))->delete($c);
    }

    #[DataProvider('oddSearches')]
    public function test_odd_search_text_is_literal(string $q, int $expected): void
    {
        foreach (['100% kraft', 'kraft_box', "Chef's tray", 'كوب ورقي', 'Plain cup'] as $name) {
            $this->makeProduct($name);
        }
        $this->assertSame($expected, (new Products($this->db))->search(new ProductQuery(q: $q))['total']);
    }

    public static function oddSearches(): array
    {
        return [['%', 1], ['_', 1], ["chef's", 1], ['كوب', 1], ['☕', 0], ["' OR 1=1 --", 0], ['\\', 0]];
    }
}
