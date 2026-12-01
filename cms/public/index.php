<?php
require __DIR__ . '/../vendor/autoload.php';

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

ini_set('display_errors', '0');
$config = Config::load(getenv('OSLO_CONFIG') ?: __DIR__ . '/../config.php');
$secure = str_starts_with((string) $config->get('app.url'), 'https://');
$app = new App($config, Db::connect($config), new NativeSession($secure, $config->get('app.storage') . '/sessions'));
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
