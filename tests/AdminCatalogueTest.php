<?php
namespace Oslo\Tests;

final class AdminCatalogueTest extends TestCase
{
    private function fields(array $over = []): array
    {
        return $over + ['name' => 'Paper cup', 'category_id' => '', 'material_id' => '', 'badge' => '', 'sizes' => "4 oz\n8 oz\n\n", 'price' => '165',
            'sku' => '', 'short_description' => '', 'pack_quantity' => '1000', 'options' => 'No lid', 'specs' => "Capacity: 8 oz\nColours: black: matt", 'published' => '1'];
    }

    private function create(array $over = [], ?array $file = null)
    {
        return $this->post('/admin/products/new', $this->fields($over), ['image' => $file ?? $this->upload('cup.png', $this->png())]);
    }

    private function product(): array
    {
        $id = $this->count_('SELECT MAX(id) FROM products');
        return (new \Oslo\Data\Products($this->db))->find($id);
    }

    public function test_create_stores_every_editor_field(): void
    {
        $this->actingAsAdmin();
        $this->assertSame(303, $this->create()->status);
        $p = $this->product();
        $this->assertSame(['4 oz', '8 oz'], $p['sizes']);
        $this->assertSame(['No lid'], $p['options']);
        $this->assertSame([['label' => 'Capacity', 'value' => '8 oz'], ['label' => 'Colours', 'value' => 'black: matt']], $p['specs']);
        $this->assertSame('165.00', $p['price_qar']);
        $this->assertSame(1000, (int) $p['pack_quantity']);
        $this->assertMatchesRegularExpression('#^/uploads/products/[a-f0-9]{32}\.webp$#', $p['image_path']);
        $this->assertFileExists($this->tmp . '/public' . $p['image_path']);
    }

    public function test_bad_uploads_are_refused_with_a_field_message(): void
    {
        $this->actingAsAdmin();
        $big = $this->png() . str_repeat('0', 8 * 1024 * 1024);
        foreach ([
            $this->upload('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
            $this->upload('shell.jpg', '<?php echo 1;'),
            $this->upload('big.png', $big),
            $this->upload('huge.png', $this->png(6001, 10)),
        ] as $file) {
            $r = $this->create([], $file);
            $this->assertSame(422, $r->status, $file['name']);
            $this->assertStringContainsString('class="err"', $r->body);
        }
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM products'));
        $this->assertSame([], glob($this->tmp . '/public/uploads/*/*'));
    }

    public function test_large_image_is_resized_to_webp(): void
    {
        $this->actingAsAdmin();
        $this->create([], $this->upload('big.png', $this->png(3000, 1500)));
        [$w, $h, $type] = getimagesize($this->tmp . '/public' . $this->product()['image_path']);
        $this->assertSame([1200, 600, IMAGETYPE_WEBP], [$w, $h, $type]);
    }

    public function test_blank_price_means_on_request_and_bad_price_keeps_typed_values(): void
    {
        $this->actingAsAdmin();
        $this->create(['price' => '']);
        $this->assertNull($this->product()['price_qar']);
        foreach (['-1', 'abc', '1e3', '999999999'] as $bad) {
            $r = $this->create(['name' => 'Typed name', 'price' => $bad]);
            $this->assertSame(422, $r->status, $bad);
            $this->assertStringContainsString('value="Typed name"', $r->body);
        }
        $this->assertSame(1, $this->count_('SELECT COUNT(*) FROM products'));
    }

    public function test_new_product_needs_an_image_but_editing_keeps_the_old_one(): void
    {
        $this->actingAsAdmin();
        $none = ['name' => '', 'tmp_name' => '', 'size' => 0, 'error' => UPLOAD_ERR_NO_FILE];
        $this->assertSame(422, $this->create([], $none)->status);
        $this->create();
        $before = $this->product();
        $r = $this->post('/admin/products/' . $before['id'], $this->fields(['name' => 'Renamed', 'published' => '']), ['image' => $none]);
        $this->assertSame(303, $r->status);
        $after = $this->product();
        $this->assertSame([$before['image_path'], $before['slug'], 'Renamed', 0], [$after['image_path'], $after['slug'], $after['name'], (int) $after['published']]);
    }

    public function test_categories_and_lists_can_be_managed(): void
    {
        $this->actingAsAdmin();
        $r = $this->post('/admin/categories/new', ['name' => 'Cups', 'sort' => '2'], ['image' => $this->upload('c.png', $this->png())]);
        $this->assertSame(303, $r->status);
        $category = $this->count_('SELECT id FROM categories');
        $this->create(['category_id' => (string) $category]);
        $this->assertSame(422, $this->post("/admin/categories/$category/delete")->status);
        $this->assertSame(303, $this->post('/admin/lookups/materials', ['name' => 'PET'])->status);
        $material = $this->count_('SELECT id FROM materials');
        $this->assertSame(303, $this->post("/admin/lookups/materials/$material/delete")->status);
        $this->assertSame(404, $this->post('/admin/lookups/admin_users', ['name' => 'x'])->status);
        foreach (['/admin/products', '/admin/categories', '/admin/lookups', '/admin/products/new', "/admin/categories/$category"] as $page) {
            $this->assertSame(200, $this->get($page)->status, $page);
        }
    }

    public function test_signed_out_posts_change_nothing(): void
    {
        $this->assertSame(302, $this->create()->status);
        $this->post('/admin/categories/new', ['name' => 'X', 'sort' => '0']);
        $this->post('/admin/lookups/materials', ['name' => 'X']);
        $this->assertSame(0, $this->count_('SELECT (SELECT COUNT(*) FROM products) + (SELECT COUNT(*) FROM categories) + (SELECT COUNT(*) FROM materials)'));
    }
}
