<?php
namespace Oslo\Admin;

use Oslo\Data\Admins;
use Oslo\Data\Migrator;
use Oslo\HostCheck;
use Oslo\Http\App;
use Oslo\Http\Request;
use Oslo\Http\Response;
use Oslo\Import\CatalogueImporter;
use Oslo\Uploads\ImageStore;

/** First-time setup from the browser, for hosts without SSH. Open only with the setup token and before any admin exists. */
final class SetupSteps
{
    public static function routes(App $app): void
    {
        $app->router->post('/admin/setup/database', self::database(...));
        $app->router->post('/admin/setup/import', self::import(...));
    }

    public static function prepared(App $app): bool
    {
        return (bool) $app->db->query("SHOW TABLES LIKE 'admin_users'")->fetchColumn();
    }

    public static function open(App $app, string $key): bool
    {
        $token = (string) $app->config->get('app.setup_token', '');
        return strlen($token) >= 16 && hash_equals($token, $key)
            && (!self::prepared($app) || (new Admins($app->db))->count() === 0);
    }

    private static function source(App $app): ?string
    {
        $dir = (string) $app->config->get('app.import_source', dirname(__DIR__, 2) . '/import-source');
        return is_file("$dir/products.html") ? $dir : null;
    }

    public static function view(App $app, string $key, array $values, array $errors): array
    {
        $pending = !self::prepared($app)
            || count(glob(dirname(__DIR__, 2) . '/database/migrations/*.sql')) > (int) $app->db->query('SELECT COUNT(*) FROM migrations')->fetchColumn();
        return ['key' => $key, 'values' => $values, 'errors' => $errors, 'checks' => HostCheck::run($app->config), 'pending' => $pending,
            'canImport' => !$pending && self::source($app) !== null,
            'products' => $pending ? 0 : (int) $app->db->query('SELECT COUNT(*) FROM products')->fetchColumn()];
    }

    private static function back(App $app, string $key, string $message): Response
    {
        return Page::done($app, $message, '/admin/setup?key=' . rawurlencode($key));
    }

    public static function database(App $app, Request $req): Response
    {
        $key = $req->input('key');
        if (!self::open($app, $key)) {
            return $app->error($req, 404, 'Page not found.');
        }
        Migrator::run($app->db, dirname(__DIR__, 2) . '/database/migrations');
        return self::back($app, $key, 'The database is ready.');
    }

    public static function import(App $app, Request $req): Response
    {
        $key = $req->input('key');
        $source = self::source($app);
        if (!self::open($app, $key) || !self::prepared($app) || $source === null) {
            return $app->error($req, 404, 'Page not found.');
        }
        @set_time_limit(300);   // images are re-encoded
        $importer = new CatalogueImporter($app->db, new ImageStore($app->config->get('app.public')));
        $choices = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/database/seed/price-choices.json'), true, 512, JSON_THROW_ON_ERROR);
        $result = $importer->import($importer->scan($source), $choices);
        $hidden = count($result['hidden']);
        return self::back($app, $key, "Imported {$result['imported']} new products." . ($hidden ? " $hidden stay hidden until you set their price in Products." : ''));
    }
}
