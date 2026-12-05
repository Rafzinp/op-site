<?php
namespace Oslo\Admin;

use Oslo\Data\Settings;
use Oslo\Google\Analytics;
use Oslo\Google\Connection;
use Oslo\Google\GoogleError;
use Oslo\Google\SearchConsole;
use Oslo\Http\App;
use Oslo\Http\Request;
use Oslo\Http\Response;

/** The Google service account key and Analytics property that the Analytics screen reads. */
final class GoogleController
{
    public static function routes(App $app): void
    {
        $app->router->get('/admin/google', fn (App $a) => self::show($a, (new Connection($a->db, $a->config))->property(), (new Connection($a->db, $a->config))->searchConsoleSite()));
        $app->router->post('/admin/google', self::save(...));
        $app->router->post('/admin/google/disconnect', function (App $a) {
            (new Connection($a->db, $a->config))->removeKey();
            return Page::done($a, 'The Google key was removed.', '/admin/google');
        });
    }

    private static function show(App $app, string $property, string $site, array $errors = [], int $status = 200): Response
    {
        $connection = new Connection($app->db, $app->config);
        return Page::render($app, 'google', ['email' => $connection->email(), 'property' => $property, 'site' => $site, 'errors' => $errors], 'Google connection', $status);
    }

    private static function save(App $app, Request $req): Response
    {
        $connection = new Connection($app->db, $app->config);
        $property = $req->input('property');
        $site = $req->input('site');
        $json = trim((string) ($req->post['key'] ?? ''));
        $errors = [];
        if ($property !== '' && !preg_match('/^\d{5,15}$/', $property)) {
            $errors['property'] = 'Use the numeric property ID from Analytics (digits only), not the G- measurement ID.';
        }
        $normalized = $site === '' ? '' : SearchConsole::normalizeSite($site);
        if ($normalized === null) {
            $errors['site'] = 'Use the property exactly as Search Console shows it: https://www.example.com/ or sc-domain:example.com';
        }
        $key = null;
        if ($json !== '') {
            [$key, $problem] = Connection::parseKey($json);
            if ($key === null) {
                $errors['key'] = $problem;
            }
        }
        if ($errors) {
            return self::show($app, $property, $site, $errors, 422);
        }
        if ($key !== null) {
            $connection->saveKey($key);
        }
        (new Settings($app->db))->save(['google.analytics_property' => $property, 'google.search_console_site' => (string) $normalized]);
        $ok = $failed = [];
        foreach ([
            'Google Analytics' => [$connection->analyticsReady(), fn () => Analytics::report($app, $property, 7, true)],
            'Search Console' => [$connection->searchConsoleReady(), fn () => SearchConsole::report($app, (string) $normalized, 7, true)],
        ] as $name => [$ready, $test]) {
            if (!$ready) {
                continue;
            }
            try {
                $test();
                $ok[] = "$name is connected.";
            } catch (GoogleError $e) {
                $failed[] = $e->getMessage();
            }
        }
        if ($failed) {
            return Page::done($app, 'Saved, but it is not working yet. ' . implode(' ', $failed), '/admin/google');
        }
        return Page::done($app, $ok ? 'Saved. ' . implode(' ', $ok) : 'Saved. Add the key and a property to connect Google.', '/admin/google');
    }
}
