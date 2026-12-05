<?php
namespace Oslo\Tests;

use Oslo\Data\Products;
use Oslo\Import\CatalogueImporter;
use Oslo\Uploads\ImageStore;

final class ImportTest extends TestCase
{
    private const ROOT = __DIR__ . '/../backup/static-v1';

    private function importer(): CatalogueImporter
    {
        return new CatalogueImporter($this->db, new ImageStore($this->tmp . '/public'));
    }

    public function test_scan_reports_exactly_the_disagreeing_prices(): void
    {
        $conflicts = $this->importer()->scan(self::ROOT)['conflicts'];
        ksort($conflicts);
        $this->assertSame([
            'bagasse-burger-box' => [null, 260.0],
            'brown-ripple-wall-hot-coffee-cup' => [148.0, 165.0],
            'eco-bagasse-square-bowl-pet-lid' => [null, 88.0],
            'kraft-deli-box-kdb' => [96.0, 240.0],
            'kraft-lunch-box' => [96.0, 196.0, 210.0],
        ], $conflicts);
    }

    public function test_unchosen_conflicts_are_imported_hidden_without_a_price(): void
    {
        $importer = $this->importer();
        $scan = $importer->scan(self::ROOT);
        $result = $importer->import($scan, []);
        $this->assertEqualsCanonicalizing(array_keys($scan['conflicts']), $result['hidden']);
        foreach ($result['hidden'] as $slug) {
            $this->assertSame(1, $this->count_('SELECT COUNT(*) FROM products WHERE slug = ? AND published = 0 AND price_qar IS NULL', [$slug]), $slug);
        }
        $this->assertSame(16, $this->count_('SELECT COUNT(*) FROM categories'));
        $this->assertGreaterThan(0, $this->count_('SELECT COUNT(*) FROM products WHERE published = 1 AND price_qar IS NULL'));
        $this->assertSame(0, $this->count_("SELECT COUNT(*) FROM products WHERE image_path NOT LIKE '/uploads/%'"));
    }

    public function test_a_choice_publishes_even_after_a_first_import_and_nothing_is_duplicated(): void
    {
        $importer = $this->importer();
        $scan = $importer->scan(self::ROOT);
        $importer->import($scan, []);
        $count = $this->count_('SELECT COUNT(*) FROM products');
        $this->db->exec("UPDATE products SET name = 'Admin edit' WHERE slug = 'hot-cup-lids-black'");
        $second = $importer->import($scan, ['brown-ripple-wall-hot-coffee-cup' => 165]);
        $this->assertSame(0, $second['imported']);
        $this->assertSame($count, $this->count_('SELECT COUNT(*) FROM products'));
        $this->assertSame(16, $this->count_('SELECT COUNT(*) FROM categories'));
        $cup = (new Products($this->db))->findPublished('brown-ripple-wall-hot-coffee-cup');
        $this->assertSame('165.00', $cup['price_qar']);
        $this->assertSame(1, $this->count_("SELECT COUNT(*) FROM products WHERE name = 'Admin edit'"));
    }

    public function test_detail_page_fields_come_from_the_product_page(): void
    {
        $importer = $this->importer();
        $importer->import($importer->scan(self::ROOT), ['brown-ripple-wall-hot-coffee-cup' => 165]);
        $cup = (new Products($this->db))->findPublished('brown-ripple-wall-hot-coffee-cup');
        $this->assertSame('OP-RC-008', $cup['sku']);
        $this->assertSame(1000, (int) $cup['pack_quantity']);
        $this->assertSame(['No lid', 'Black lid', 'Brown sleeve'], $cup['options']);
        $this->assertSame(['4 oz', '8 oz'], $cup['sizes']);
        $this->assertSame('Paper cups', $cup['category_name']);
        $this->assertContains(['label' => 'Pack size', 'value' => '1,000 pcs / carton'], $cup['specs']);
        $this->assertNotEmpty($cup['related']);
    }
}
