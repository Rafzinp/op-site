<?php
namespace Oslo\Tests;

use Oslo\Data\Products;
use Oslo\Data\Quotes;
use Oslo\Http\Response;
use Oslo\Security\FormGuard;
use PHPUnit\Framework\Attributes\DataProvider;

final class QuoteTest extends TestCase
{
    private const KEY = '3f2c1a9e-1111-4222-8333-944455556666';

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeProduct('Cup', ['price_qar' => '165']);
        $this->makeProduct('Bowl', ['price_qar' => null]);
        $this->makeProduct('Gone', ['published' => 0]);
    }

    private function submit(array $over = [], array $files = [], ?int $ageSeconds = 60): Response
    {
        $data = $over + [
            'source' => 'form', 'submission_key' => self::KEY, 'name' => 'Sam Lee', 'company' => 'Cafe', 'email' => 'sam@example.test',
            'phone' => '+974 5500 0000', 'area' => 'Lusail', 'needed_by' => '', 'note' => '', 'lpo' => '', 'custom_printing' => '0', 'website' => '',
            'started_at' => FormGuard::stamp($this->config, time() - $ageSeconds),
            'items' => json_encode([['slug' => 'cup', 'size' => '8 oz', 'option' => '', 'quantity' => 10, 'price' => 1]]),
        ];
        return $this->post('/api/quote', $data, $files);
    }

    private function row(): array
    {
        return $this->db->query('SELECT * FROM quote_requests ORDER BY id DESC LIMIT 1')->fetch();
    }

    private function outbox(string $kind): array
    {
        $s = $this->db->prepare('SELECT * FROM email_outbox WHERE kind = ?');
        $s->execute([$kind]);
        return $s->fetchAll();
    }

    public function test_stores_request_with_server_prices_and_reference(): void
    {
        $r = $this->submit(['items' => json_encode([['slug' => 'cup', 'quantity' => 10, 'price' => 1], ['slug' => 'bowl', 'quantity' => 2]])]);
        $this->assertSame(201, $r->status, $r->body);
        $row = $this->row();
        $this->assertSame('OP-' . (10000 + $row['id']), json_decode($r->body)->reference);
        $this->assertSame(['Pending', '1650.00', 1], [$row['status'], $row['estimate_qar'], (int) $row['has_unpriced']]);
        $items = (new Quotes($this->db))->find((int) $row['id'])['items'];
        $this->assertSame(['165.00', null], array_column($items, 'unit_price'));
        $this->assertSame(['Cup', 'Bowl'], array_column($items, 'name'));
    }

    public function test_email_is_required_on_the_form_but_not_the_drawer(): void
    {
        $r = $this->submit(['email' => '']);
        $this->assertSame(422, $r->status);
        $this->assertArrayHasKey('email', json_decode($r->body, true)['errors']);
        $this->assertSame(201, $this->submit(['email' => '', 'source' => 'drawer'])->status);
        $this->assertCount(1, $this->outbox('quote-team'));
        $this->assertCount(0, $this->outbox('quote-customer'));
    }

    public static function invalid(): array
    {
        return [
            'no name' => [['name' => ''], 'name'], 'long name' => [['name' => str_repeat('a', 81)], 'name'],
            'short phone' => [['phone' => '+974 123'], 'phone'], 'bad email' => [['email' => 'x@', 'source' => 'drawer'], 'email'],
            'nothing asked' => [['items' => '[]', 'note' => ''], 'items'], 'zero quantity' => [['items' => '[{"slug":"cup","quantity":0}]'], 'items'],
            'huge quantity' => [['items' => '[{"slug":"cup","quantity":10001}]'], 'items'], 'broken json' => [['items' => '{{'], 'items'],
            'too many lines' => [['items' => json_encode(array_fill(0, 51, ['slug' => 'cup', 'quantity' => 1]))], 'items'],
            'bad date' => [['needed_by' => '2026-02-31'], 'needed_by'], 'bad source' => [['source' => 'x'], 'form'],
            'bad key' => [['submission_key' => 'abc'], 'form'],
        ];
    }

    #[DataProvider('invalid')]
    public function test_invalid_input_stores_nothing(array $over, string $field): void
    {
        $r = $this->submit($over);
        $this->assertSame(422, $r->status, $r->body);
        $this->assertArrayHasKey($field, json_decode($r->body, true)['errors']);
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM quote_requests'));
    }

    public function test_a_note_alone_is_enough(): void
    {
        $this->assertSame(201, $this->submit(['items' => '[]', 'note' => 'Custom size please'])->status);
    }

    public function test_unavailable_products_are_named_and_nothing_is_stored(): void
    {
        $r = $this->submit(['items' => '[{"slug":"cup","quantity":1},{"slug":"gone","quantity":1},{"slug":"cup8oz","quantity":1}]']);
        $this->assertSame(422, $r->status);
        $this->assertSame([['slug' => 'gone', 'name' => 'Gone'], ['slug' => 'cup8oz', 'name' => 'cup8oz']], json_decode($r->body, true)['removed']);
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM quote_requests'));
    }

    public function test_same_submission_key_returns_same_reference_once(): void
    {
        $a = $this->submit();
        $b = $this->submit();
        $this->assertSame(json_decode($a->body)->reference, json_decode($b->body)->reference);
        $this->assertSame(1, $this->count_('SELECT COUNT(*) FROM quote_requests'));
        $this->assertCount(1, $this->outbox('quote-team'));
    }

    public function test_request_is_kept_when_mail_cannot_be_sent(): void
    {
        file_put_contents($this->tmp . '/storage/mail', 'a file where the mail folder should be');
        $this->assertSame(201, $this->submit()->status);
        $this->app->afterResponse();
        $this->assertSame(1, $this->count_('SELECT COUNT(*) FROM quote_requests'));
        $this->assertSame(2, $this->count_("SELECT COUNT(*) FROM email_outbox WHERE status = 'pending'"));
    }

    public function test_mail_goes_to_the_team_and_the_customer(): void
    {
        $this->submit(['note' => "Line one\r\nBcc: evil@example.test"]);
        $this->assertSame('sales@oslopack.com', $this->outbox('quote-team')[0]['recipient']);
        $this->assertSame('sam@example.test', $this->outbox('quote-customer')[0]['recipient']);
        $this->assertStringContainsString('10 × Cup', $this->outbox('quote-team')[0]['body']);
    }

    public function test_trap_field_and_instant_or_forged_submissions_store_nothing(): void
    {
        $this->assertSame(422, $this->submit(['website' => 'http://spam.test'])->status);
        $this->assertSame(422, $this->submit([], [], 1)->status);
        $this->assertSame(422, $this->submit(['started_at' => (time() - 60) . '.forged'])->status);
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM quote_requests'));
    }

    public function test_sixth_submission_in_ten_minutes_is_refused(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->assertSame(201, $this->submit(['submission_key' => sprintf('00000000-0000-4000-8000-%012d', $i)])->status);
        }
        $this->assertSame(429, $this->submit(['submission_key' => '00000000-0000-4000-8000-000000000099'])->status);
    }

    public function test_artwork_rules(): void
    {
        $pdf = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF";
        foreach ([
            $this->upload('art.exe', $pdf), $this->upload('art.pdf', '<?php echo 1;'), $this->upload('art.png', $pdf),
            $this->upload('art.svg', '<svg/>'), $this->upload('big.pdf', $pdf . str_repeat('0', 20 * 1024 * 1024)),
            ['name' => 'x.pdf', 'tmp_name' => '', 'size' => 0, 'error' => UPLOAD_ERR_INI_SIZE],
        ] as $file) {
            $r = $this->submit([], ['artwork' => $file]);
            $this->assertSame(422, $r->status, $file['name']);
            $this->assertArrayHasKey('artwork', json_decode($r->body, true)['errors']);
        }
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM quote_requests'));
        $this->db->exec('DELETE FROM rate_limits');
        $r = $this->submit([], ['artwork' => $this->upload('Logo final.AI', $pdf)]);
        $this->assertSame(201, $r->status, $r->body);
        $row = $this->row();
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}\.ai$/', $row['artwork_path']);
        $this->assertSame('Logo final.AI', $row['artwork_name']);
        $this->assertFileExists($this->tmp . '/storage/artwork/' . $row['artwork_path']);
        $this->assertSame([], glob($this->tmp . '/public/uploads/artwork/*'));
    }

    public function test_status_and_total_can_be_set(): void
    {
        $this->submit();
        $q = new Quotes($this->db);
        $id = (int) $this->row()['id'];
        $q->setStatus($id, 'Quoted');
        $q->setQuotedTotal($id, 1500.0);
        $this->assertSame(['Quoted', '1500.00'], [$q->find($id)['status'], $q->find($id)['quoted_total']]);
        $this->assertCount(1, $q->list('Quoted', 'sam'));
        $this->assertCount(0, $q->list('Pending', ''));
        $this->expectException(\InvalidArgumentException::class);
        $q->setStatus($id, 'Lost');
    }

    public function test_a_used_product_cannot_be_deleted(): void
    {
        $this->submit();
        $products = new Products($this->db);
        $products->delete($this->count_("SELECT id FROM products WHERE slug = 'bowl'"));
        $this->assertSame(2, $this->count_('SELECT COUNT(*) FROM products'));
        $this->expectException(\DomainException::class);
        $products->delete($this->count_("SELECT id FROM products WHERE slug = 'cup'"));
    }
}
