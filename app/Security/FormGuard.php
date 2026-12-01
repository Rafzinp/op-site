<?php
namespace Oslo\Security;

use Oslo\Config;
use Oslo\Http\Request;

/** Spam checks without a CAPTCHA: a hidden field people leave empty, and a signed "form shown at" time. */
final class FormGuard
{
    private const MIN_SECONDS = 3;

    public static function stamp(Config $config, ?int $time = null): string
    {
        $time ??= time();
        return $time . '.' . hash_hmac('sha256', "form:$time", (string) $config->get('app.key'));
    }

    public static function passes(Config $config, Request $request): bool
    {
        if ($request->input('website') !== '') {
            return false;
        }
        $stamp = $request->input('started_at');
        // split first: casting "123.e4…" straight to a number would read it as an exponent
        $time = (int) explode('.', $stamp, 2)[0];
        return hash_equals(self::stamp($config, $time), $stamp) && time() - $time >= self::MIN_SECONDS;
    }

    public static function validKey(string $key): bool
    {
        return (bool) preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/', $key);
    }

    public static function newKey(): string
    {
        $h = bin2hex(random_bytes(16));
        return substr($h, 0, 8) . '-' . substr($h, 8, 4) . '-4' . substr($h, 13, 3) . '-8' . substr($h, 17, 3) . '-' . substr($h, 20, 12);
    }
}
