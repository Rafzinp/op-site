<?php
namespace Oslo\Tests;

use Oslo\Config;
use Oslo\Data\Migrator;
use Oslo\HostCheck;
use Oslo\Http\App;
use PHPUnit\Framework\Attributes\DataProvider;

final class SetupTest extends TestCase
{
    private const KEY = 'setup-token-for-tests';

    protected function setUp(): void
    {
        parent::setUp();
        $values = ['db' => ['dsn' => getenv('OSLO_TEST_DSN'), 'user' => get_current_user(), 'password' => ''],
            'app' => ['url' => 'https://example.test', 'storage' => $this->tmp . '/storage', 'public' => $this->tmp . '/public',
                'key' => str_repeat('k', 40), 'setup_token' => self::KEY, 'import_source' => __DIR__ . '/../backup/static-v1'],
            'mail' => ['driver' => 'file']];
        $this->config = Config::fromArray($values);
        $this->app = new App($this->config, $this->db, $this->session);
    }

    protected function tearDown(): void
    {
        Migrator::run($this->db, __DIR__ . '/../database/migrations');   // leave the shared schema complete
        parent::tearDown();
    }

    private function emptyDatabase(): void
    {
        $this->db->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach ($this->db->query('SHOW TABLES')->fetchAll(\PDO::FETCH_COLUMN) as $table) {
            $this->db->exec("DROP TABLE `$table`");
        }
        $this->db->exec('SET FOREIGN_KEY_CHECKS=1');
    }

    public function test_a_host_without_ssh_can_be_set_up_from_the_browser(): void
    {
        $this->emptyDatabase();
        $page = $this->get('/admin/setup', ['key' => self::KEY]);
        $this->assertSame(200, $page->status, $page->body);
        $this->assertStringContainsString('PHP 8.3 or newer', $page->body);
        $this->assertStringContainsString('Prepare the database', $page->body);
        $this->assertStringNotContainsString('name="password"', $page->body, 'no account form before the tables exist');

        $this->assertSame(303, $this->post('/admin/setup/database', ['key' => self::KEY])->status);
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM admin_users'));
        $this->assertSame(303, $this->post('/admin/setup/import', ['key' => self::KEY])->status);
        $this->assertSame(16, $this->count_('SELECT COUNT(*) FROM categories'));
        $products = $this->count_('SELECT COUNT(*) FROM products');
        $this->post('/admin/setup/import', ['key' => self::KEY]);
        $this->assertSame($products, $this->count_('SELECT COUNT(*) FROM products'));

        $r = $this->post('/admin/setup', ['key' => self::KEY, 'name' => 'Owner', 'email' => 'o@example.test', 'password' => 'owner-long-password']);
        $this->assertSame(303, $r->status);
        $this->assertSame(1, $this->count_('SELECT COUNT(*) FROM admin_users'));
    }

    public static function setupRoutes(): array
    {
        return [['/admin/setup/database'], ['/admin/setup/import'], ['/admin/setup']];
    }

    #[DataProvider('setupRoutes')]
    public function test_setup_is_closed_without_the_key_or_once_an_admin_exists(string $route): void
    {
        $this->assertSame(404, $this->post($route, ['key' => 'wrong-key-wrong-key'])->status);
        $this->makeAdmin();
        $this->assertSame(404, $this->post($route, ['key' => self::KEY])->status);
        $this->assertSame(0, $this->count_('SELECT COUNT(*) FROM products'));
    }

    public function test_host_check_covers_the_configured_folders(): void
    {
        $labels = array_column(HostCheck::run($this->config), 'ok', 'label');
        $this->assertTrue($labels['storage folder is writable']);
        $this->assertTrue($labels['uploads folder is writable']);
        chmod($this->tmp . '/public/uploads', 0500);
        $this->assertFalse(array_column(HostCheck::run($this->config), 'ok', 'label')['uploads folder is writable']);
        chmod($this->tmp . '/public/uploads', 0700);
    }
}
