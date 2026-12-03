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
        $this->db = self::freshDatabase($this->config);
        $this->session = new ArraySession();
        $this->app = new App($this->config, $this->db, $this->session);
    }

    private static ?PDO $shared = null;

    /** The schema is built once per run; each test starts with empty tables and the migrations' own rows. */
    private static function freshDatabase(Config $config): PDO
    {
        $dir = __DIR__ . '/../database/migrations';
        $first = self::$shared === null;
        $db = self::$shared ??= Db::connect($config);
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        $db->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach ($db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table) {
            if ($first) {
                $db->exec("DROP TABLE `$table`");
            } elseif ($table !== 'migrations') {
                $db->exec("DELETE FROM `$table`");
            }
        }
        $db->exec('SET FOREIGN_KEY_CHECKS=1');
        if ($first) {
            Migrator::run($db, $dir);
        } else {
            foreach (glob("$dir/*.sql") as $file) {
                foreach (preg_split('/;\s*$/m', file_get_contents($file)) as $sql) {
                    if (str_starts_with(ltrim($sql), 'INSERT')) {
                        $db->exec($sql);
                    }
                }
            }
        }
        return $db;
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->tmp));
    }

    protected const PASSWORD = 'correct-horse-battery';

    protected function makeAdmin(string $email = 'admin@example.test', bool $active = true, int $roleId = 1): int
    {
        $this->db->prepare('INSERT INTO admin_users (name, email, password_hash, active, role_id) VALUES (?, ?, ?, ?, ?)')
            ->execute(['Admin', $email, password_hash(self::PASSWORD, PASSWORD_DEFAULT), (int) $active, $roleId]);
        return (int) $this->db->lastInsertId();
    }

    /** Signs in a person whose role is the one with this name (Administrator, Editor, Sales, Viewer, or one a test made). */
    protected function actingAsRole(string $role, string $email = 'person@example.test'): array
    {
        $roleId = (int) $this->db->query('SELECT id FROM roles WHERE name = ' . $this->db->quote($role))->fetchColumn();
        return $this->actingAsAdmin($email, $roleId);
    }

    /** A role that may do exactly these things. */
    protected function makeRole(string $name, array $caps): int
    {
        $this->db->prepare('INSERT INTO roles (name, is_admin) VALUES (?, 0)')->execute([$name]);
        $id = (int) $this->db->lastInsertId();
        foreach ($caps as $cap) {
            $this->db->prepare('INSERT INTO role_capabilities (role_id, capability) VALUES (?, ?)')->execute([$id, $cap]);
        }
        return $id;
    }

    protected function actingAsAdmin(string $email = 'admin@example.test', int $roleId = 1): array
    {
        $id = $this->makeAdmin($email, true, $roleId);
        (new \Oslo\Security\AdminAuth($this->app))->establish((new \Oslo\Data\Admins($this->db))->find($id));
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

    /** A $_FILES entry for a generated image or any bytes. */
    protected function upload(string $name, string $bytes): array
    {
        $path = $this->tmp . '/' . bin2hex(random_bytes(5));
        file_put_contents($path, $bytes);
        return ['name' => $name, 'tmp_name' => $path, 'size' => strlen($bytes), 'error' => UPLOAD_ERR_OK, 'type' => 'ignored/ignored'];
    }

    protected function png(int $w = 40, int $h = 30): string
    {
        $image = imagecreatetruecolor($w, $h);
        ob_start();
        imagepng($image);
        return ob_get_clean();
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
