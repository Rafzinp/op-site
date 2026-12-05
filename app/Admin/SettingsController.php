<?php
namespace Oslo\Admin;

use Oslo\Data\Settings;
use Oslo\Db;
use Oslo\Google\Secrets;
use Oslo\Http\App;
use Oslo\Http\Request;
use Oslo\Http\Response;
use Oslo\Mail\Message;
use Oslo\Mail\Senders;

/** Site-wide options in tabs. Each screen saves on its own. */
final class SettingsController
{
    /** Rules that allow more than the usual 300 characters. */
    private const LONG = ['robots' => 1500, 'code' => 10000];
    /**
     * screen => [title, fields, note?, tab?]. A field is name => [label, rule, extra?]; extra may hold type (text, textarea, toggle, select, secret), hint, options, rows.
     * A screen with a tab label appears in the tab row of the Settings pages.
     */
    private const SCREENS = [
        'announcement' => ['Header & announcement', [
            'announce.delivery_line' => ['Delivery line', 'text'],
            'announce.deal_text' => ['Deal text', 'text'],
            'announce.deal_url' => ['Deal link', 'link'],
        ]],
        'general' => ['Settings', [
            'site.name' => ['Site name', 'text', ['hint' => 'Used in link previews and search data.']],
            'site.tagline' => ['Tagline', 'optional'],
            'site.description' => ['Default search description', 'optional', ['type' => 'textarea', 'rows' => 3, 'hint' => 'Used when a page has no description of its own.']],
        ], null, 'General'],
        'business' => ['Settings', [
            'contact.phone_1' => ['Phone', 'text'],
            'contact.phone_2' => ['Second phone', 'optional'],
            'contact.mobile_1' => ['Mobile', 'optional'],
            'contact.mobile_2' => ['Main mobile (shown in the header)', 'text'],
            'contact.whatsapp' => ['WhatsApp number, digits only with country code', 'digits'],
            'contact.email' => ['Public email', 'email'],
            'contact.address' => ['Address', 'text'],
            'contact.po_box' => ['P.O. box and city', 'optional'],
            'notify.email' => ['Send new requests and messages to', 'email'],
        ], null, 'Contact'],
        'hours' => ['Settings', [
            'hours.days_1' => ['First row: days', 'hours', ['hint' => 'For example Sunday to Thursday.']],
            'hours.time_1' => ['First row: hours', 'hours', ['hint' => 'For example 8:00 AM to 5:00 PM.']],
            'hours.days_2' => ['Second row: days', 'hours', ['hint' => 'For example Friday and Saturday.']],
            'hours.time_2' => ['Second row: hours', 'hours', ['hint' => 'For example Closed.']],
        ], 'Shown in the footer of the website. Leave a row empty to hide it.', 'Business hours'],
        'footer' => ['Settings', [
            'footer.tagline' => ['Footer headline', 'text'],
            'footer.copyright' => ['Copyright text (after the year)', 'text'],
            'footer.button1_text' => ['First button: label', 'optional', ['hint' => 'Leave empty to hide the button.']],
            'footer.button1_url' => ['First button: address', 'optionallink', ['hint' => 'Leave empty for the quote form.']],
            'footer.button2_text' => ['Second button: label', 'optional', ['hint' => 'Leave empty to hide the button.']],
            'footer.button2_url' => ['Second button: address', 'optionallink', ['hint' => 'Leave empty to open WhatsApp.']],
        ], null, 'Footer'],
        'reading' => ['Settings', [
            'reading.products_per_page' => ['Products shown before "Load more"', 'int:4:48', ['hint' => 'A number from 4 to 48.']],
        ], null, 'Reading'],
        'seo' => ['Settings', [
            'seo.live_url' => ['Live website address', 'origin', ['hint' => 'For example https://www.oslopack.com. Used in sitemap, canonical and link-preview addresses. Leave empty to use the address in the server settings.']],
            'seo.hide_site' => ['Hide the whole website from search engines', 'toggle', ['hint' => 'Turn on while the site is being built. It adds noindex to every page and blocks crawlers in robots.txt.']],
            'seo.ai_training' => ['Allow AI training crawlers', 'toggle', ['hint' => 'GPTBot, ClaudeBot, Google-Extended and similar. AI answer and search crawlers are always allowed.']],
            'seo.robots_extra' => ['Extra robots.txt rules', 'robots', ['type' => 'textarea', 'rows' => 5, 'hint' => 'One rule per line, for example Disallow: /private/. Only User-agent, Disallow, Allow, Crawl-delay and Sitemap lines are accepted.']],
        ], null, 'SEO'],
        'tracking' => ['Settings', [
            'seo.ga4_id' => ['Google Analytics measurement ID (looks like G-ABC123XYZ, leave empty to turn off)', 'ga4'],
            'seo.gtm_id' => ['Google Tag Manager ID (looks like GTM-ABC123)', 'gtm', ['hint' => 'Tag Manager can load other tools, so those tools are allowed to run on public pages once this is set.']],
            'seo.gsc_verification' => ['Google Search Console verification code (only the code from content="…")', 'gsc'],
            'seo.bing_verification' => ['Bing Webmaster verification code', 'bing', ['hint' => '32 letters and numbers.']],
            'seo.clarity_id' => ['Microsoft Clarity project ID', 'clarity'],
            'seo.pixel_id' => ['Meta (Facebook) Pixel ID', 'pixel', ['hint' => 'Digits only.']],
            'seo.default_image' => ['Default image for link previews (a page such as /assets/img/…, or a full https:// address)', 'link'],
        ], 'Your sitemap is at /sitemap.xml: submit it in Google Search Console. These tools use cookies, so mention them in your privacy policy. They run on public pages only, never in the admin.', 'Integrations'],
        'scripts' => ['Settings', [
            'scripts.head' => ['Code in the head', 'code', ['type' => 'textarea', 'rows' => 6, 'mono' => true]],
            'scripts.body_open' => ['Code right after the opening body tag', 'code', ['type' => 'textarea', 'rows' => 4, 'mono' => true]],
            'scripts.body_close' => ['Code before the closing body tag (chat widgets go here)', 'code', ['type' => 'textarea', 'rows' => 6, 'mono' => true]],
        ], 'This code runs on every public page. Paste only code from a source you trust. When any code is set, the website allows it and the sites it loads scripts from, which relaxes the site\'s security policy a little.', 'Scripts'],
        'email' => ['Settings', [
            'mail.from' => ['From address', 'optionalemail', ['hint' => 'Leave empty to use the server settings.']],
            'mail.from_name' => ['From name', 'optional'],
            'mail.host' => ['SMTP host', 'host', ['hint' => 'Leave empty to keep the mail settings from the server.']],
            'mail.port' => ['SMTP port', 'port', ['hint' => 'Standard mail ports only: 587 (TLS), 465 (SSL), 25 or 2525.']],
            'mail.encryption' => ['Encryption', 'enc', ['type' => 'select', 'options' => ['tls' => 'TLS (port 587)', 'ssl' => 'SSL (port 465)', 'none' => 'None']]],
            'mail.user' => ['SMTP username', 'optional'],
            'mail.password' => ['SMTP password', 'secret', ['type' => 'secret']],
        ], null, 'Email'],
    ];
    /** Settings screens that still answer at their older addresses. */
    private const LEGACY = ['business', 'tracking'];

    public static function routes(App $app): void
    {
        $app->router->get('/admin/settings', fn () => Response::redirect('/admin/settings/general'));
        foreach (array_keys(self::SCREENS) as $screen) {
            foreach (array_unique(array_filter([$screen === 'announcement' ? '/admin/announcement' : "/admin/settings/$screen", in_array($screen, self::LEGACY, true) ? "/admin/$screen" : null])) as $path) {
                $app->router->get($path, fn (App $a) => self::show($a, $screen, (new Settings($a->db))->all(), [], 200, $path));
                $app->router->post($path, fn (App $a, Request $r) => self::save($a, $r, $screen, $path));
            }
        }
        $app->router->post('/admin/settings/email/test', self::testEmail(...));
    }

    private static function show(App $app, string $screen, array $values, array $errors = [], int $status = 200, string $action = ''): Response
    {
        [$title, $fields, $note] = self::SCREENS[$screen] + [2 => null];
        $tabs = [];
        foreach (self::SCREENS as $key => $s) {
            if (isset($s[3])) {
                $tabs[$key] = $s[3];
            }
        }
        return Page::render($app, 'settings', [
            'screen' => $screen, 'note' => $note, 'fields' => $fields, 'values' => $values, 'errors' => $errors, 'action' => $action,
            'tabs' => isset(self::SCREENS[$screen][3]) ? $tabs : [], 'hasPassword' => $screen === 'email' && self::password($app) !== '',
        ], $title, $status);
    }

    private static function password(App $app): string
    {
        $stored = Db::run($app->db, "SELECT value FROM integrations WHERE name = 'mail.password'")->fetchColumn();
        return $stored ? (string) Secrets::decrypt($app->config, (string) $stored) : '';
    }

    private static function error(string $rule, string $value): ?string
    {
        $max = self::LONG[$rule] ?? 300;
        if (mb_strlen($value) > $max) {
            return 'Use ' . number_format($max) . ' characters or fewer.';
        }
        $optional = ['optional', 'optionalemail', 'ga4', 'gsc', 'gtm', 'bing', 'clarity', 'pixel', 'hours', 'https', 'origin', 'robots', 'code', 'host', 'secret', 'toggle', 'optionallink'];
        if ($value === '') {
            return in_array($rule, $optional, true) ? null : 'This is required.';
        }
        if (str_starts_with($rule, 'int:')) {
            [, $min, $maxInt] = explode(':', $rule);
            return preg_match('/^\d{1,3}$/', $value) && (int) $value >= (int) $min && (int) $value <= (int) $maxInt ? null : "Use a whole number from $min to $maxInt.";
        }
        return match ($rule) {
            'email', 'optionalemail' => filter_var($value, FILTER_VALIDATE_EMAIL) ? null : 'Enter a valid email address.',
            'digits' => preg_match('/^\d{8,15}$/', $value) ? null : 'Use 8 to 15 digits, no spaces or +.',
            // a page on this site, or a full https address
            'link', 'optionallink' => preg_match('#^(/(?![/\\\\])[^\s\\\\]*|https://[^\s\\\\]+)$#', $value) ? null : 'Use a page such as /products.html, or a full https:// address.',
            'https' => preg_match('#^https://[^\s\\\\<>"\']+$#', $value) ? null : 'Use a full https:// address.',
            'origin' => preg_match('#^https://[a-z0-9]([a-z0-9.-]*[a-z0-9])?(:\d{2,5})?$#i', $value) ? null : 'Use the address without a path, for example https://www.example.com.',
            'ga4' => preg_match('/^G-[A-Z0-9]{4,14}$/', $value) ? null : 'Use the ID that starts with G-, for example G-ABC123XYZ.',
            'gtm' => preg_match('/^GTM-[A-Z0-9]{4,10}$/', $value) ? null : 'Use the ID that starts with GTM-, for example GTM-ABC123.',
            'gsc' => preg_match('/^[A-Za-z0-9_-]{20,100}$/', $value) ? null : 'Paste only the code, not the whole tag.',
            'bing' => preg_match('/^[A-Fa-f0-9]{32}$/', $value) ? null : 'Use the 32-character code from Bing Webmaster Tools.',
            'clarity' => preg_match('/^[a-z0-9]{6,12}$/', $value) ? null : 'Use the project ID from Microsoft Clarity (6 to 12 lowercase letters and numbers).',
            'pixel' => preg_match('/^\d{8,18}$/', $value) ? null : 'Use the digits-only Pixel ID.',
            'host' => preg_match('/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/i', $value) ? null : 'Use a host name such as smtp.example.com.',
            'port' => in_array($value, ['25', '465', '587', '2525'], true) ? null : 'Use a standard mail port: 25, 465, 587 or 2525.',
            'enc' => in_array($value, ['tls', 'ssl', 'none'], true) ? null : 'Choose one from the list.',
            'robots' => self::robotsError($value),
            default => null,
        };
    }

    private static function robotsError(string $value): ?string
    {
        foreach (preg_split('/\R/', $value) ?: [] as $line) {
            if (trim($line) !== '' && (!preg_match('/^(User-agent|Disallow|Allow|Crawl-delay|Sitemap):\s*[\x21-\x7E ]{0,200}$/i', trim($line)) && !str_starts_with(trim($line), '#'))) {
                return 'Only User-agent, Disallow, Allow, Crawl-delay and Sitemap lines are accepted.';
            }
        }
        return null;
    }

    private static function save(App $app, Request $req, string $screen, string $action): Response
    {
        $values = $errors = [];
        $password = null;
        foreach (self::SCREENS[$screen][1] as $name => $def) {
            $rule = $def[1];
            $extra = $def[2] ?? [];
            $field = str_replace('.', '_', $name);
            if (($extra['type'] ?? '') === 'secret') {
                $password = (string) ($req->post[$field] ?? '');
                if (mb_strlen($password) > 200) {
                    $errors[$field] = 'Use 200 characters or fewer.';
                }
                continue;
            }
            $values[$name] = $rule === 'toggle' ? ($req->input($field) === '1' ? '1' : '0') : $req->input($field);
            if ($problem = self::error($rule, $values[$name])) {
                $errors[$field] = $problem;
            }
        }
        if ($errors) {
            return self::show($app, $screen, $values, $errors, 422, $action);
        }
        (new Settings($app->db))->save($values);
        if ($password !== null && $password !== '') {
            Db::run($app->db, "INSERT INTO integrations (name, value) VALUES ('mail.password', ?) ON DUPLICATE KEY UPDATE value = VALUES(value)", [Secrets::encrypt($app->config, $password)]);
        }
        return Page::done($app, 'Saved. The website shows the change now.', $action);
    }

    /** Sends one email straight away with the saved settings, so a wrong password shows up now and not when a customer writes. */
    private static function testEmail(App $app, Request $req): Response
    {
        $to = (string) ((new \Oslo\Security\AdminAuth($app))->user()['email'] ?? '');
        try {
            Senders::fromConfig($app->config, $app->db)->send(new Message($to, 'Test email from your oslopack admin', "This is a test.\n\nIf you can read it, your email settings work.", null, 'test'));
            return Page::done($app, "Test email sent to $to.", '/admin/settings/email');
        } catch (\Throwable $e) {
            // the detail goes to the log: showing a server's own reply would let this button probe other hosts
            $app->log($e);
            return Page::done($app, 'The test email could not be sent. Check the host, port, encryption, username and password, then try again.', '/admin/settings/email');
        }
    }
}
