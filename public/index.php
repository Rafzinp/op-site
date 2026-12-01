<?php
ini_set('display_errors', '0');

/** A plain page for the visitor; the reason goes to the error log only. */
$unavailable = static function (string $reason): never {
    error_log('oslopack cannot start: ' . $reason);
    http_response_code(503);
    header('Content-Type: text/html; charset=utf-8');
    header('Retry-After: 300');
    echo '<!doctype html><meta charset="utf-8"><title>oslopack</title><p style="font:18px system-ui;margin:15vh auto;max-width:28rem;padding:0 1rem">The site is temporarily unavailable. Please try again shortly.</p>';
    exit;
};
// two layouts: the upload package (public_html/ next to the private oslopack-app/ folder)
// and the repository (public/ inside the project)
$packaged = dirname(__DIR__) . '/oslopack-app';
$root = is_dir($packaged) ? $packaged : dirname(__DIR__);
if (!is_file($root . '/vendor/autoload.php')) {
    $unavailable('application files not found: the oslopack-app folder must be next to the web root');
}
require $root . '/vendor/autoload.php';

$configFile = getenv('OSLO_CONFIG') ?: $root . '/config.php';

use Oslo\Config;
use Oslo\Db;
use Oslo\Http\App;
use Oslo\Http\Request;
use Oslo\Security\NativeSession;

// PHP's built-in server: let it serve existing files itself
if (PHP_SAPI === 'cli-server') {
    $file = __DIR__ . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    if (is_file($file) && !str_ends_with($file, '.php')) {
        return false;
    }
}

try {
    $config = Config::load($configFile);
    if ($problems = $config->problems()) {
        $unavailable(implode('; ', $problems));
    }
    $db = Db::connect($config);
} catch (\Throwable $e) {
    // a database error message can contain the user name, so only its type and code are logged
    $unavailable($e instanceof \PDOException ? 'database connection failed (code ' . $e->getCode() . ')' : $e->getMessage());
}
$secure = str_starts_with((string) $config->get('app.url'), 'https://');
$app = new App($config, $db, new NativeSession($secure, $config->get('app.storage') . '/sessions'));
$response = $app->handle(Request::fromGlobals());
ignore_user_abort(true);
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();   // do not hold up the visitor's next request while mail is sent
}
$response->send();
if (function_exists('fastcgi_finish_request')) {
    fastcgi_finish_request();
} elseif (function_exists('litespeed_finish_request')) {
    litespeed_finish_request();
}
$app->afterResponse();
