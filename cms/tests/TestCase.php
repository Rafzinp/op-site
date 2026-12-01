<?php
namespace Oslo\Tests;

use Oslo\Config;
use Oslo\Data\Migrator;
use Oslo\Db;
use Oslo\Http\App;
use Oslo\Http\Request;
use Oslo\Http\Response;
use Oslo\Security\ArraySession;
use Oslo\Security\Csrf;
use PDO;

abstract class TestCase extends \PHPUnit\Framework\TestCase
{
    protected PDO $db;
    protected App $app;
    protected Config $config;
    protected ArraySession $session;
    protected string $tmp;
    protected string $ip = '203.0.113.5';

    protected function setUp(): void
    {
        $this->tmp = sys_get_temp_dir() . '/oslo-test-' . bin2hex(random_bytes(6));
        mkdir($this->tmp . '/storage/logs', 0700, true);
        mkdir($this->tmp . '/public/uploads', 0700, true);
        $this->config = Config::fromArray([
            'db' => ['dsn' => getenv('OSLO_TEST_DSN'), 'user' => get_current_user(), 'password' => ''],
            'app' => ['url' => 'https://example.test', 'storage' => $this->tmp . '/storage', 'public' => $this->tmp . '/public', 'key' => str_repeat('k', 40), 'setup_token' => 'setup-token-for-tests'],
            'mail' => ['driver' => 'file', 'from' => 'no-reply@example.test', 'from_name' => 'oslopack'],
        ]);
        $this->db = Db::connect($this->config);
        $this->db->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach ($this->db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table) {
            $this->db->exec("DROP TABLE `$table`");
        }
        $this->db->exec('SET FOREIGN_KEY_CHECKS=1');
        Migrator::run($this->db, __DIR__ . '/../database/migrations');
        $this->session = new ArraySession();
        $this->app = new App($this->config, $this->db, $this->session);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->tmp));
    }

    protected const PASSWORD = 'correct-horse-battery';

    protected function makeAdmin(string $email = 'admin@example.test', bool $active = true): int
    {
        $this->db->prepare('INSERT INTO admin_users (name, email, password_hash, active) VALUES (?, ?, ?, ?)')
            ->execute(['Admin', $email, password_hash(self::PASSWORD, PASSWORD_DEFAULT), (int) $active]);
        return (int) $this->db->lastInsertId();
    }

    protected function actingAsAdmin(string $email = 'admin@example.test'): array
    {
        $id = $this->makeAdmin($email);
        $this->session->set('admin_id', $id);
        return ['id' => $id, 'email' => $email];
    }

    protected function count_(string $sql, array $params = []): int
    {
        $s = $this->db->prepare($sql);
        $s->execute($params);
        return (int) $s->fetchColumn();
    }

    /** Creates a published product; any column in $over replaces the default. */
    protected function makeProduct(string $name, array $over = []): int
    {
        return (new \Oslo\Data\Products($this->db))->save(null, $over + [
            'name' => $name, 'category_id' => null, 'material_id' => null, 'sku' => null, 'short_description' => '',
            'price_qar' => '100.00', 'pack_quantity' => null, 'badge' => null, 'image_path' => '/assets/img/cup.jpg', 'published' => 1,
            'sizes' => [], 'options' => [], 'specs' => [], 'related' => [], 'types' => [],
        ]);
    }

    protected function lookup(string $table, string $name): int
    {
        $lookups = new \Oslo\Data\Categories($this->db);
        return $table === 'categories'
            ? $lookups->save(null, ['name' => $name, 'image_path' => '/assets/img/cup.jpg', 'sort' => 0])
            : (new \Oslo\Data\Lookups($this->db))->add($table, $name);
    }

    protected function get(string $path, array $query = []): Response
    {
        return $this->app->handle(new Request('GET', $path, $query, server: ['REMOTE_ADDR' => $this->ip]));
    }

    protected function post(string $path, array $data = [], array $files = [], bool $csrf = true): Response
    {
        if ($csrf) {
            $data['_csrf'] = Csrf::token($this->session);
        }
        return $this->app->handle(new Request('POST', $path, [], $data, $files, ['REMOTE_ADDR' => $this->ip]));
    }
}
