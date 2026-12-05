<?php
namespace Oslo;

/** What the server must provide. Used by bin/check-host and by the browser setup page. */
final class HostCheck
{
    /** @return array<int, array{label: string, ok: bool, detail: string}> */
    public static function run(?Config $config = null): array
    {
        $bytes = static function (string $v): int {
            $n = (int) $v;
            return match (strtoupper(substr(trim($v), -1))) { 'G' => $n << 30, 'M' => $n << 20, 'K' => $n << 10, default => $n };
        };
        $checks = [];
        $add = static function (string $label, bool $ok, string $detail = '') use (&$checks): void {
            $checks[] = ['label' => $label, 'ok' => $ok, 'detail' => $detail];
        };
        $add('PHP 8.3 or newer', PHP_VERSION_ID >= 80300, PHP_VERSION);
        foreach (['pdo_mysql', 'mbstring', 'openssl', 'fileinfo', 'gd', 'dom'] as $extension) {
            $add("extension $extension", extension_loaded($extension));
        }
        $add('GD can write WebP', function_exists('imagewebp'));
        $add('upload_max_filesize at least 20M', $bytes((string) ini_get('upload_max_filesize')) >= 20 << 20, (string) ini_get('upload_max_filesize'));
        $add('post_max_size at least 22M', $bytes((string) ini_get('post_max_size')) >= 22 << 20, (string) ini_get('post_max_size'));
        if ($config) {
            $storage = (string) $config->get('app.storage');
            $uploads = $config->get('app.public') . '/uploads';
            $add('storage folder is writable', is_dir($storage) && is_writable($storage));
            $add('uploads folder is writable', is_dir($uploads) && is_writable($uploads));
            $problems = $config->problems();
            $add('config.php is complete', !$problems, implode('; ', $problems));
        }
        return $checks;
    }
}
