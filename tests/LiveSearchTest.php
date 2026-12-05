<?php
namespace Oslo\Tests;

/** The list that appears under the search bar while a visitor types. */
final class LiveSearchTest extends TestCase
{
    private function find(string $q): array
    {
        $response = $this->get('/api/search', ['q' => $q]);
        $this->assertSame(200, $response->status);
        return json_decode($response->body, true, 8, JSON_THROW_ON_ERROR);
    }

    public function test_matches_carry_what_a_result_row_shows(): void
    {
        $this->makeProduct('Hot cup lids, black', ['price_qar' => '71', 'sizes' => ['8 oz', '12 oz']]);
        $this->makeProduct('Kraft bag', ['price_qar' => null]);

        $this->assertSame(['query' => 'lids', 'total' => 1, 'products' => [[
            'name' => 'Hot cup lids, black', 'url' => '/product/hot-cup-lids-black', 'image' => '/assets/img/cup.jpg',
            'sizes' => ['8 oz', '12 oz'], 'price' => 'From QAR 71 / carton',
        ]]], $this->find('  lids '));
        $this->assertSame('Price on request', $this->find('kraft')['products'][0]['price']);
    }

    public function test_six_rows_and_the_full_count(): void
    {
        for ($i = 1; $i <= 9; $i++) {
            $this->makeProduct("Cup $i");
        }
        // the number of products per catalogue page does not change the length of this list
        (new \Oslo\Data\Settings($this->db))->save(['reading.products_per_page' => '4']);
        $data = $this->find('cup');
        $this->assertSame(9, $data['total']);
        $this->assertCount(6, $data['products']);
    }

    public function test_hidden_and_trashed_products_never_appear(): void
    {
        $this->makeProduct('Secret cup', ['published' => 0]);
        $gone = $this->makeProduct('Old cup');
        $this->db->exec("UPDATE products SET deleted_at = NOW() WHERE id = $gone");
        $this->assertSame(['query' => 'cup', 'total' => 0, 'products' => []], $this->find('cup'));
    }

    public function test_fewer_than_two_characters_finds_nothing(): void
    {
        $this->makeProduct('Cup');
        foreach (['', ' ', 'c', ' c '] as $q) {
            $this->assertSame(0, $this->find($q)['total'], "'$q'");
        }
        $this->assertSame(0, json_decode($this->get('/api/search', ['q' => ['cup']])->body, true)['total']);
    }

    public function test_searching_starts_no_session(): void
    {
        $this->makeProduct('Cup');
        $this->find('cup');
        $this->assertNull($this->session->get('csrf'));
    }
}
