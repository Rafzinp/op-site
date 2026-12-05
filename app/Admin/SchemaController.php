<?php
namespace Oslo\Admin;

use Oslo\Data\Settings;
use Oslo\Db;
use Oslo\Http\App;
use Oslo\Http\Request;
use Oslo\Http\Response;
use Oslo\Site\Seo;

/** Structured data (JSON-LD): choose per page whether it is automatic, your own, or off, and switch each automatic type site-wide. */
final class SchemaController
{
    public const MODES = ['auto' => ['Automatic', 'Generated from the page content. Nothing to maintain.'], 'custom' => ['Custom', 'Your own JSON-LD replaces the automatic one.'], 'off' => ['Off', 'No structured data on this page.']];
    private const SWITCHES = [
        'schema.organization' => 'Organization / local business (home page)',
        'schema.website' => 'WebSite + site search (home page)',
        'schema.breadcrumbs' => 'Breadcrumbs (all pages with a trail)',
        'schema.product' => 'Product (product pages)',
        'schema.faq' => 'FAQ (product pages with questions and answers)',
    ];

    public static function routes(App $app): void
    {
        $app->router->get('/admin/schema', self::index(...));
        $app->router->get('/admin/schema/edit', self::edit(...));
        $app->router->post('/admin/schema/edit', self::save(...));
        $app->router->get('/admin/schema/settings', fn (App $a) => self::settings($a, (new Settings($a->db))->all()));
        $app->router->post('/admin/schema/settings', self::saveSettings(...));
    }

    private static function index(App $app, Request $req): Response
    {
        $entries = Seo::entries($app->db);
        $tab = $req->param('tab') === 'products' ? 'products' : 'pages';
        $counts = ['pages' => 0, 'products' => 0];
        foreach ($entries as $entry) {
            $counts[$entry['kind'] === 'Product' ? 'products' : 'pages']++;
        }
        $q = mb_strtolower($req->param('q'));
        $rows = array_filter($entries, static fn (array $e): bool => ($e['kind'] === 'Product') === ($tab === 'products') && ($q === '' || str_contains(mb_strtolower($e['label']), $q)));
        return Page::render($app, 'schema', ['rows' => $rows, 'modes' => Seo::overrides($app->db), 'tab' => $tab, 'counts' => $counts, 'q' => $req->param('q')], 'Schema');
    }

    private static function edit(App $app, Request $req): Response
    {
        $path = $req->param('path');
        $entries = Seo::entries($app->db);
        if (!isset($entries[$path])) {
            return $app->error($req, 404, 'Page not found.');
        }
        $o = Seo::overrides($app->db)[$path] ?? [];
        return self::form($app, $path, $entries[$path], ['mode' => $o['schema_mode'] ?? 'auto', 'custom' => $o['schema_custom'] ?? '']);
    }

    private static function form(App $app, string $path, array $entry, array $values, array $errors = [], int $status = 200): Response
    {
        $auto = Seo::automatic($app, $path);
        return Page::render($app, 'schema-edit', [
            'path' => $path, 'entry' => $entry, 'values' => $values, 'errors' => $errors,
            'auto' => $auto === null ? '' : json_encode($auto, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG),
        ], 'Edit schema', $status);
    }

    private static function save(App $app, Request $req): Response
    {
        $path = $req->input('path');
        $entries = Seo::entries($app->db);
        if (!isset($entries[$path])) {
            return $app->error($req, 404, 'Page not found.');
        }
        $mode = array_key_exists($req->input('mode'), self::MODES) ? $req->input('mode') : 'auto';
        $custom = trim((string) ($req->post['custom'] ?? ''));
        $errors = [];
        if ($mode === 'custom') {
            [$blocks, $problem] = Seo::parseCustom($custom);
            if ($blocks === null) {
                $errors['custom'] = $problem;
            }
        }
        if ($errors) {
            return self::form($app, $path, $entries[$path], ['mode' => $mode, 'custom' => $custom], $errors, 422);
        }
        // the custom text is kept while the mode is automatic or off, so switching back loses nothing
        Db::run($app->db, 'INSERT INTO seo_meta (path, schema_mode, schema_custom) VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE schema_mode = VALUES(schema_mode), schema_custom = VALUES(schema_custom)', [$path, $mode, $custom === '' ? null : $custom]);
        Seo::tidy($app->db, $path);
        return Page::done($app, 'Saved. The website shows the change now.', '/admin/schema');
    }

    private static function settings(App $app, array $values, array $errors = [], int $status = 200): Response
    {
        return Page::render($app, 'schema-settings', ['switches' => self::SWITCHES, 'values' => $values, 'errors' => $errors], 'Schema settings', $status);
    }

    private static function saveSettings(App $app, Request $req): Response
    {
        $values = [];
        foreach (array_keys(self::SWITCHES) as $name) {
            $values[$name] = $req->input(str_replace('.', '_', $name)) === '1' ? '1' : '0';
        }
        $values['schema.legal_name'] = $req->input('schema_legal_name');
        $values['schema.founded'] = $req->input('schema_founded');
        $values['schema.logo'] = $req->input('schema_logo');
        $lines = array_values(array_filter(array_map('trim', preg_split('/\R/', (string) ($req->post['schema_profiles'] ?? '')) ?: [])));
        $values['schema.profiles'] = implode("\n", $lines);

        $errors = [];
        if (mb_strlen($values['schema.legal_name']) > 120) {
            $errors['schema_legal_name'] = 'Use 120 characters or fewer.';
        }
        if ($values['schema.founded'] !== '' && !preg_match('/^(19|20)\d{2}$/', $values['schema.founded'])) {
            $errors['schema_founded'] = 'Use a four-digit year, for example 2011.';
        }
        if ($values['schema.logo'] !== '' && !preg_match('#^(/(?![/\\\\])[^\s\\\\]*|https://[^\s\\\\]+)$#', $values['schema.logo'])) {
            $errors['schema_logo'] = 'Use a path such as /assets/img/logo.png, or a full https:// address.';
        }
        foreach ($lines as $line) {
            if (!preg_match('#^https://[^\s\\\\]+$#', $line) || mb_strlen($line) > 200) {
                $errors['schema_profiles'] = 'Put one full https:// address on each line.';
                break;
            }
        }
        if (mb_strlen($values['schema.profiles']) > 500) {
            $errors['schema_profiles'] = 'That is too long. Use fewer links.';
        }
        if ($errors) {
            return self::settings($app, $values, $errors, 422);
        }
        (new Settings($app->db))->save($values);
        return Page::done($app, 'Saved. The website shows the change now.', '/admin/schema/settings');
    }
}
