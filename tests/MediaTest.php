<?php
namespace Oslo\Tests;

use Oslo\Data\Media;

final class MediaTest extends TestCase
{
    private function pdf(): string
    {
        return "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";
    }

    private function zip(): string
    {
        $file = $this->tmp . '/' . bin2hex(random_bytes(4)) . '.zip';
        $zip = new \ZipArchive();
        $zip->open($file, \ZipArchive::CREATE);
        $zip->addFromString('[Content_Types].xml', '<Types/>');
        $zip->close();
        return (string) file_get_contents($file);
    }

    private function send(array $files, string $field = 'files')
    {
        return $this->post('/admin/media', [], [$field => $files]);
    }

    private function row(string $like): array
    {
        return $this->db->query('SELECT * FROM media WHERE name LIKE ' . $this->db->quote($like) . ' ORDER BY id DESC LIMIT 1')->fetch() ?: [];
    }

    public function test_images_are_resized_to_webp_and_listed(): void
    {
        $this->actingAsAdmin();
        $r = $this->send([$this->upload('Summer banner.png', $this->png(2000, 1000))]);
        $this->assertSame(303, $r->status);
        $this->assertStringContainsString('1 file uploaded.', $this->session->get('flash'));
        $m = $this->row('Summer banner%');
        $this->assertSame(['image', 'image/webp', 1200, 600], [$m['kind'], $m['mime'], (int) $m['width'], (int) $m['height']]);
        $this->assertMatchesRegularExpression('#^/uploads/media/[a-f0-9]{32}\.webp$#', $m['path']);
        $this->assertFileExists($this->tmp . '/public' . $m['path']);
        $page = $this->get('/admin/media')->body;
        $this->assertStringContainsString('Summer banner.png', $page);
        $this->assertStringContainsString('1200×600', $page);
        $this->assertStringContainsString('src="' . $m['path'] . '"', $page);
    }

    public function test_documents_are_stored_under_random_names_and_listed(): void
    {
        $this->actingAsAdmin();
        $this->send([$this->upload('Price list 2026.pdf', $this->pdf()), $this->upload('Terms.docx', $this->zip()), $this->upload('data.csv', "a,b\n1,2\n"), $this->upload('notes.txt', 'hello')]);
        $this->assertStringContainsString('4 files uploaded.', $this->session->get('flash'));
        $pdf = $this->row('Price list%');
        $this->assertSame(['document', 'application/pdf'], [$pdf['kind'], $pdf['mime']]);
        $this->assertMatchesRegularExpression('#^/uploads/files/[a-f0-9]{32}\.pdf$#', $pdf['path']);
        $this->assertSame($this->pdf(), file_get_contents($this->tmp . '/public' . $pdf['path']));
        $this->assertSame(4, $this->count_("SELECT COUNT(*) FROM media WHERE kind = 'document'"));
        $this->assertStringContainsString('PDF', $this->get('/admin/media', ['kind' => 'document'])->body);
    }

    public function test_unsafe_or_unknown_files_are_refused_with_a_reason(): void
    {
        $this->actingAsAdmin();
        $bad = [
            $this->upload('shell.php', '<?php echo 1;'), $this->upload('page.html', '<script>alert(1)</script>'), $this->upload('logo.svg', '<svg onload="alert(1)"/>'),
            $this->upload('fake.pdf', 'this is not a pdf'), $this->upload('fake.png', 'not an image'), $this->upload('tool.exe', "MZ\x90\x00"), $this->upload('archive.zip', $this->zip()),
            $this->upload('.htaccess', 'Options +ExecCGI'), $this->upload('shell.php.pdf', '<?php echo 1;'), $this->upload('noext', 'x'), $this->upload('anim.gif', 'GIF89a'),
        ];
        $this->send($bad);
        $this->assertStringContainsString('0 files uploaded.', $this->session->get('flash'));
        $this->assertStringContainsString('Not uploaded:', $this->session->get('flash'));
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM media'));
        $this->assertSame([], glob($this->tmp . '/public/uploads/*/*') ?: []);
    }

    public function test_one_bad_file_does_not_stop_the_good_ones(): void
    {
        $this->actingAsAdmin();
        $this->send([$this->upload('good.pdf', $this->pdf()), $this->upload('bad.php', '<?php'), $this->upload('ok.png', $this->png())]);
        $flash = (string) $this->session->get('flash');
        $this->assertStringContainsString('2 files uploaded.', $flash);
        $this->assertStringContainsString('bad.php', $flash);
        $this->assertSame(2, $this->count_('SELECT COUNT(*) FROM media'));
    }

    public function test_the_size_limits_and_the_file_count_limit(): void
    {
        $this->actingAsAdmin();
        $this->send([$this->upload('big.pdf', $this->pdf() . str_repeat('a', 15 * 1024 * 1024 + 1))]);
        $this->assertStringContainsString('too large', (string) $this->session->get('flash'));
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM media'));
        $many = array_map(fn ($i) => $this->upload("f$i.txt", "file $i"), range(1, 22));
        $this->send($many);
        $this->assertStringContainsString('20 files uploaded.', $this->session->get('flash'));
        $this->assertStringContainsString('Only 20 files can be uploaded at once', $this->session->get('flash'));
        $this->assertSame(20, $this->count_('SELECT COUNT(*) FROM media'));
    }

    public function test_either_upload_shape_and_nothing_chosen(): void
    {
        $this->actingAsAdmin();
        $a = $this->upload('a.txt', 'A');
        $b = $this->upload('b.txt', 'B');
        // the shape PHP builds for a field named files[]
        $this->send(['name' => [$a['name'], $b['name']], 'type' => ['', ''], 'tmp_name' => [$a['tmp_name'], $b['tmp_name']], 'error' => [0, 0], 'size' => [1, 1]]);
        $this->assertSame(2, $this->count_('SELECT COUNT(*) FROM media'));
        $this->send($this->upload('c.txt', 'C'), 'file');
        $this->assertSame(3, $this->count_('SELECT COUNT(*) FROM media'));
        $this->post('/admin/media');
        $this->assertStringContainsString('Choose one or more files', $this->session->get('flash'));
        $this->send([['name' => '', 'tmp_name' => '', 'error' => UPLOAD_ERR_NO_FILE, 'size' => 0, 'type' => '']]);
        $this->assertStringContainsString('Choose one or more files', $this->session->get('flash'));
    }

    public function test_file_names_are_escaped_and_cleaned(): void
    {
        $this->actingAsAdmin();
        $this->send([$this->upload('<img src=x onerror=alert(1)>.pdf', $this->pdf()), $this->upload('../../etc/passwd.txt', 'x')]);
        $body = $this->get('/admin/media')->body;
        $this->assertStringNotContainsString('<img src=x', $body);
        $this->assertStringContainsString('img src=x onerror=alert(1).pdf', $body);
        $this->assertSame('passwd.txt', $this->row('%passwd%')['name']);
        $this->assertSame([], array_filter(glob($this->tmp . '/public/uploads/files/*'), static fn ($f) => !preg_match('#/[a-f0-9]{32}\.(pdf|txt)$#', $f)));
    }

    public function test_filters_search_counts_and_paging(): void
    {
        $this->actingAsAdmin();
        $this->send([$this->upload('alpha.png', $this->png()), $this->upload('beta.pdf', $this->pdf()), $this->upload('gamma.txt', 'g')]);
        $all = $this->get('/admin/media')->body;
        foreach (['All files (3)', 'Images (1)', 'Documents (2)'] as $tab) {
            $this->assertStringContainsString($tab, $all, $tab);
        }
        $images = $this->get('/admin/media', ['kind' => 'image'])->body;
        $this->assertStringContainsString('alpha.png', $images);
        $this->assertStringNotContainsString('beta.pdf', $images);
        $this->assertStringContainsString('beta.pdf', $this->get('/admin/media', ['q' => 'beta'])->body);
        $this->assertStringContainsString('All files (1)', $this->get('/admin/media', ['q' => 'beta'])->body);
        $this->assertSame(200, $this->get('/admin/media', ['kind' => 'x', 'page' => '999', 'q' => '%_'])->status);
        for ($i = 1; $i <= 25; $i++) {
            file_put_contents($this->tmp . "/public/uploads/media/p$i.webp", 'RIFF');
            $this->db->exec("INSERT INTO media (path, name, kind, mime, size) VALUES ('/uploads/media/p$i.webp', 'bulk $i', 'image', 'image/webp', 10)");
        }
        $this->assertStringContainsString('1–24 of 28', $this->get('/admin/media')->body);
        $this->assertStringContainsString('25–28 of 28', $this->get('/admin/media', ['page' => '2'])->body);
    }

    public function test_deleting_removes_the_file_and_the_row(): void
    {
        $this->actingAsAdmin();
        $this->send([$this->upload('gone.pdf', $this->pdf())]);
        $m = $this->row('gone%');
        $file = $this->tmp . '/public' . $m['path'];
        $this->assertFileExists($file);
        $this->assertSame(303, $this->post('/admin/media/' . $m['id'] . '/delete')->status);
        $this->assertFileDoesNotExist($file);
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM media'));
        $this->assertSame(404, $this->post('/admin/media/99999/delete')->status);
    }

    public function test_a_file_shown_on_a_product_or_category_cannot_be_deleted(): void
    {
        $this->actingAsAdmin();
        $this->create_product_with_image('Shown cup');
        $m = $this->row('cup.png%');
        $this->assertSame('image', $m['kind']);
        $this->post('/admin/media/' . $m['id'] . '/delete');
        $this->assertStringContainsString('in use by product Shown cup', (string) $this->session->get('flash'));
        $this->assertFileExists($this->tmp . '/public' . $m['path']);
        $this->assertSame(1, $this->count_("SELECT COUNT(*) FROM media WHERE id = {$m['id']}"));
        $this->post('/admin/categories/new', ['name' => 'Cups', 'sort' => '1'], ['image' => $this->upload('cat.png', $this->png())]);
        $cat = $this->row('cat.png%');
        $this->post('/admin/media/' . $cat['id'] . '/delete');
        $this->assertStringContainsString('category Cups', (string) $this->session->get('flash'));
    }

    private function create_product_with_image(string $name): void
    {
        $this->post('/admin/products/new', ['name' => $name, 'category_id' => '', 'material_id' => '', 'badge' => '', 'sizes' => '', 'price' => '10', 'sku' => '', 'short_description' => '', 'pack_quantity' => '', 'options' => '', 'specs' => '', 'published' => '1'],
            ['image' => $this->upload('cup.png', $this->png()), 'gallery' => [$this->upload('side.png', $this->png())]]);
    }

    public function test_product_uploads_appear_in_the_library_and_a_sync_finds_older_files(): void
    {
        $this->actingAsAdmin();
        $this->create_product_with_image('Library cup');
        $this->assertSame(1, $this->count_("SELECT COUNT(*) FROM media WHERE name = 'cup.png'"));
        $this->assertSame(1, $this->count_("SELECT COUNT(*) FROM media WHERE name = 'side.png'"));
        // a file that is on disk but not in the library, and a row whose file is gone
        is_dir($this->tmp . '/public/uploads/products') || mkdir($this->tmp . '/public/uploads/products', 0755, true);
        file_put_contents($this->tmp . '/public/uploads/products/' . str_repeat('a', 32) . '.webp', 'RIFF');
        $this->db->exec("INSERT INTO media (path, name, kind, mime, size) VALUES ('/uploads/media/missing.webp', 'missing', 'image', 'image/webp', 1)");
        $page = $this->get('/admin/media')->body;
        $this->assertStringContainsString(str_repeat('a', 32) . '.webp', $page);
        $this->assertStringNotContainsString('>missing<', $page);
        $this->assertSame(0, $this->count_("SELECT COUNT(*) FROM media WHERE name = 'missing'"));
    }

    public function test_a_row_pointing_outside_the_uploads_folder_never_deletes_that_file(): void
    {
        $this->actingAsAdmin();
        file_put_contents($this->tmp . '/public/outside.txt', 'keep me');
        file_put_contents($this->tmp . '/config-copy.txt', 'secret');
        $this->db->exec("INSERT INTO media (path, name, kind, mime, size) VALUES ('/outside.txt', 'outside', 'document', 'text/plain', 7), ('/uploads/../../config-copy.txt', 'dots', 'document', 'text/plain', 6)");
        foreach ($this->db->query('SELECT id FROM media')->fetchAll(\PDO::FETCH_COLUMN) as $id) {
            $this->post("/admin/media/$id/delete");
        }
        $this->assertFileExists($this->tmp . '/public/outside.txt');
        $this->assertFileExists($this->tmp . '/config-copy.txt');
    }

    public function test_the_library_needs_a_signed_in_admin_and_is_logged(): void
    {
        $this->assertSame(302, $this->get('/admin/media')->status);
        $this->assertSame(302, $this->send([$this->upload('x.txt', 'x')])->status);
        $this->assertSame(302, $this->post('/admin/media/1/delete')->status);
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM media'));
        $this->actingAsAdmin();
        $this->send([$this->upload('x.txt', 'x')]);
        $id = $this->count_('SELECT id FROM media');
        $this->post("/admin/media/$id/delete");
        $rows = $this->db->query('SELECT action, subject FROM activity_log ORDER BY id')->fetchAll(\PDO::FETCH_NUM);
        $this->assertSame([['Upload', 'media'], ['Delete', 'media file']], $rows);
    }

    public function test_the_page_has_no_inline_handlers_and_the_script_supports_dropping(): void
    {
        $this->actingAsAdmin();
        $this->send([$this->upload('x.txt', 'x')]);
        $body = $this->get('/admin/media')->body;
        $this->assertDoesNotMatchRegularExpression('#\son[a-z]+="#i', $body);
        $this->assertStringContainsString('data-dropzone', $body);
        $this->assertStringContainsString('data-dropzone', file_get_contents(__DIR__ . '/../public/assets/js/admin.js'));
    }
}
