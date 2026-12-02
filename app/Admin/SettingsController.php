<?php
namespace Oslo\Admin;

use Oslo\Data\Settings;
use Oslo\Http\App;
use Oslo\Http\Request;
use Oslo\Http\Response;

final class SettingsController
{
    /** screen => [title, fields: setting name => [label, rule]] */
    private const SCREENS = [
        'announcement' => ['Header & announcement', [
            'announce.delivery_line' => ['Delivery line', 'text'],
            'announce.deal_text' => ['Deal text', 'text'],
            'announce.deal_url' => ['Deal link', 'link'],
        ]],
        'business' => ['Business settings', [
            'contact.phone_1' => ['Phone', 'text'],
            'contact.phone_2' => ['Second phone', 'optional'],
            'contact.mobile_1' => ['Mobile', 'optional'],
            'contact.mobile_2' => ['Main mobile (shown in the header)', 'text'],
            'contact.whatsapp' => ['WhatsApp number, digits only with country code', 'digits'],
            'contact.email' => ['Public email', 'email'],
            'contact.address' => ['Address', 'text'],
            'contact.po_box' => ['P.O. box and city', 'optional'],
            'notify.email' => ['Send new requests and messages to', 'email'],
        ]],
        'tracking' => ['Tracking & verification', [
            'seo.ga4_id' => ['Google Analytics measurement ID (looks like G-ABC123XYZ, leave empty to turn off)', 'ga4'],
            'seo.gsc_verification' => ['Google Search Console verification code (only the code from content="…")', 'gsc'],
            'seo.default_image' => ['Default image for link previews (a page such as /assets/img/…, or a full https:// address)', 'link'],
        ], 'Your sitemap is at /sitemap.xml: submit it in Google Search Console. Google Analytics uses cookies, so mention it in your privacy policy.'],
    ];

    public static function routes(App $app): void
    {
        foreach (array_keys(self::SCREENS) as $screen) {
            $app->router->get("/admin/$screen", fn (App $a) => self::show($a, $screen, (new Settings($a->db))->all()));
            $app->router->post("/admin/$screen", fn (App $a, Request $r) => self::save($a, $r, $screen));
        }
    }

    private static function show(App $app, string $screen, array $values, array $errors = [], int $status = 200): Response
    {
        [$title, $fields, $note] = self::SCREENS[$screen] + [2 => ''];
        return Page::render($app, 'settings', ['screen' => $screen, 'note' => $note, 'fields' => $fields, 'values' => $values, 'errors' => $errors], $title, $status);
    }

    private static function error(string $rule, string $value): ?string
    {
        if (mb_strlen($value) > 300) {
            return 'Use 300 characters or fewer.';
        }
        if ($value === '') {
            return in_array($rule, ['optional', 'ga4', 'gsc'], true) ? null : 'This is required.';
        }
        return match ($rule) {
            'email' => filter_var($value, FILTER_VALIDATE_EMAIL) ? null : 'Enter a valid email address.',
            'digits' => preg_match('/^\d{8,15}$/', $value) ? null : 'Use 8 to 15 digits, no spaces or +.',
            // a page on this site, or a full https address
            'link' => preg_match('#^(/(?![/\\\\])[^\s\\\\]*|https://[^\s\\\\]+)$#', $value) ? null : 'Use a page such as /products.html, or a full https:// address.',
            'ga4' => preg_match('/^G-[A-Z0-9]{4,14}$/', $value) ? null : 'Use the ID that starts with G-, for example G-ABC123XYZ.',
            'gsc' => preg_match('/^[A-Za-z0-9_-]{20,100}$/', $value) ? null : 'Paste only the code, not the whole tag.',
            default => null,
        };
    }

    private static function save(App $app, Request $req, string $screen): Response
    {
        $values = $errors = [];
        foreach (self::SCREENS[$screen][1] as $name => [, $rule]) {
            $field = str_replace('.', '_', $name);
            $values[$name] = $req->input($field);
            if ($problem = self::error($rule, $values[$name])) {
                $errors[$field] = $problem;
            }
        }
        if ($errors) {
            return self::show($app, $screen, $values, $errors, 422);
        }
        (new Settings($app->db))->save($values);
        return Page::done($app, 'Saved. The website shows the change now.', "/admin/$screen");
    }
}
