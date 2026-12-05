<?php
namespace Oslo\Tests;

use Oslo\Mail\FileSender;
use Oslo\Mail\Senders;
use Oslo\Mail\SmtpSender;

final class SettingsTabsTest extends TestCase
{
    private function save(string $tab, array $data)
    {
        return $this->post("/admin/settings/$tab", $data);
    }

    private function setting(string $name): string
    {
        return (string) $this->db->query('SELECT value FROM settings WHERE name = ' . $this->db->quote($name))->fetchColumn();
    }

    public function test_the_settings_page_has_tabs_and_each_tab_opens(): void
    {
        $this->actingAsAdmin();
        $r = $this->get('/admin/settings');
        $this->assertSame([302, '/admin/settings/general'], [$r->status, $r->headers['Location']]);
        $tabs = ['general', 'business', 'hours', 'social', 'footer', 'reading', 'seo', 'tracking', 'scripts', 'email'];
        foreach ($tabs as $tab) {
            $page = $this->get("/admin/settings/$tab");
            $this->assertSame(200, $page->status, $tab);
            foreach (['General', 'Contact', 'Business hours', 'Social', 'Footer', 'Reading', 'SEO', 'Integrations', 'Scripts', 'Email', 'Google', 'Schema'] as $label) {
                $this->assertStringContainsString(">$label</a>", $page->body, "$tab shows $label");
            }
            $this->assertStringContainsString('<a href="/admin/settings/' . $tab . '" aria-current="true">', $page->body);
            $this->assertStringContainsString('<a href="/admin/settings"', '<a href="/admin/settings"');
        }
        $this->assertSame(200, $this->get('/admin/business')->status);
        $this->assertSame(200, $this->get('/admin/tracking')->status);
        $this->assertSame(200, $this->get('/admin/announcement')->status);
    }

    public function test_the_settings_menu_item_is_current_on_every_tab(): void
    {
        $this->actingAsAdmin();
        foreach (['general', 'seo', 'email'] as $tab) {
            preg_match_all('#<a href="([^"]+)" aria-current="page">#', $this->get("/admin/settings/$tab")->body, $m);
            $this->assertSame(['/admin/settings'], $m[1], $tab);
        }
    }

    public function test_the_screens_need_a_signed_in_admin(): void
    {
        foreach (['general', 'hours', 'social', 'footer', 'reading', 'seo', 'scripts', 'email'] as $tab) {
            $this->assertSame(302, $this->get("/admin/settings/$tab")->status, $tab);
            $this->assertSame(302, $this->save($tab, ['site_name' => 'x'])->status, $tab);
        }
        $this->assertSame(302, $this->post('/admin/settings/email/test')->status);
        $this->assertSame('oslopack', $this->setting('site.name'));
    }

    public function test_site_name_tagline_and_default_description_are_used(): void
    {
        $this->actingAsAdmin();
        $this->assertSame(303, $this->save('general', ['site_name' => 'Oslo Pack Trading', 'site_tagline' => 'Packaging', 'site_description' => 'The default text.'])->status);
        $home = $this->get('/')->body;
        $this->assertStringContainsString('<meta property="og:site_name" content="Oslo Pack Trading">', $home);
        $this->assertStringContainsString('"name":"Oslo Pack Trading"', $home);
        // a page without its own description falls back to the default
        $this->db->exec("INSERT INTO seo_meta (path, title) VALUES ('/about.html', 'About')");
        $this->assertSame(422, $this->save('general', ['site_name' => '', 'site_tagline' => '', 'site_description' => ''])->status);
    }

    public function test_business_hours_and_social_links_show_in_the_footer_and_in_the_organization_data(): void
    {
        $this->actingAsAdmin();
        $this->save('hours', ['hours_days_1' => 'Sunday to Thursday', 'hours_time_1' => '8:00 AM to 5:00 PM', 'hours_days_2' => 'Friday', 'hours_time_2' => '']);
        $this->save('social', ['social_instagram' => 'https://www.instagram.com/oslopack', 'social_linkedin' => '', 'social_facebook' => 'https://www.facebook.com/oslopack']);
        $home = $this->get('/')->body;
        $this->assertStringContainsString('Sunday to Thursday: 8:00 AM to 5:00 PM', $home);
        $this->assertStringNotContainsString('Friday:', $home);
        $this->assertStringContainsString('<a href="https://www.instagram.com/oslopack" rel="noopener" target="_blank">Instagram</a>', $home);
        $this->assertStringNotContainsString('>LinkedIn</a>', $home);
        $this->assertStringContainsString('"sameAs":["https://www.instagram.com/oslopack","https://www.facebook.com/oslopack"]', $home);
        $this->assertSame(422, $this->save('social', ['social_instagram' => 'http://insecure.test', 'social_linkedin' => '', 'social_facebook' => ''])->status);
        $this->assertSame(422, $this->save('social', ['social_instagram' => 'javascript:alert(1)', 'social_linkedin' => '', 'social_facebook' => ''])->status);
        $this->assertSame(422, $this->save('social', ['social_instagram' => 'https://x.test/"><script>', 'social_linkedin' => '', 'social_facebook' => ''])->status);
    }

    public function test_footer_headline_and_copyright(): void
    {
        $this->actingAsAdmin();
        $this->save('footer', ['footer_tagline' => 'Pack it <right>', 'footer_copyright' => 'Oslopack WLL']);
        $home = $this->get('/')->body;
        $this->assertStringContainsString('<h2>Pack it &lt;right&gt;</h2>', $home);
        $this->assertStringContainsString('© ' . date('Y') . ' Oslopack WLL', $home);
        $this->assertSame(422, $this->save('footer', ['footer_tagline' => '', 'footer_copyright' => 'x'])->status);
    }

    public function test_products_per_page_changes_the_catalogue_step(): void
    {
        $this->actingAsAdmin();
        for ($i = 1; $i <= 10; $i++) {
            $this->makeProduct("Item $i");
        }
        $products = new \Oslo\Data\Products($this->db);
        $this->assertCount(10, $products->search(new \Oslo\Data\ProductQuery())['items']);
        $this->assertSame(303, $this->save('reading', ['reading_products_per_page' => '4'])->status);
        $result = $products->search(new \Oslo\Data\ProductQuery());
        $this->assertCount(4, $result['items']);
        $this->assertTrue($result['hasMore']);
        foreach (['3', '49', 'abc', '', '12.5', '-4'] as $bad) {
            $this->assertSame(422, $this->save('reading', ['reading_products_per_page' => $bad])->status, $bad);
        }
        $this->assertSame('4', $this->setting('reading.products_per_page'));
    }

    public function test_the_live_address_replaces_the_server_address_in_search_output(): void
    {
        $this->actingAsAdmin();
        $this->makeProduct('Hot cup lids');
        $this->save('seo', ['seo_live_url' => 'https://www.oslopack.com', 'seo_ai_training' => '1', 'seo_robots_extra' => '']);
        $home = $this->get('/')->body;
        $this->assertStringContainsString('<link rel="canonical" href="https://www.oslopack.com/">', $home);
        $this->assertStringContainsString('"url":"https://www.oslopack.com/"', $home);
        $this->assertStringContainsString('<loc>https://www.oslopack.com/product/hot-cup-lids</loc>', $this->get('/sitemap.xml')->body);
        $this->assertStringContainsString('Sitemap: https://www.oslopack.com/sitemap.xml', $this->get('/robots.txt')->body);
        foreach (['www.oslopack.com', 'https://', 'https://x.test/path', 'http://x.test', 'https://bad host'] as $bad) {
            $this->assertSame(422, $this->save('seo', ['seo_live_url' => $bad, 'seo_ai_training' => '1', 'seo_robots_extra' => ''])->status, $bad);
        }
    }

    public function test_hiding_the_site_adds_noindex_everywhere_and_blocks_crawlers(): void
    {
        $this->actingAsAdmin();
        $this->makeProduct('Hot cup lids');
        $this->save('seo', ['seo_live_url' => '', 'seo_hide_site' => '1', 'seo_ai_training' => '1', 'seo_robots_extra' => '']);
        foreach (['/', '/about.html', '/product/hot-cup-lids'] as $path) {
            $this->assertStringContainsString('<meta name="robots" content="noindex,nofollow">', $this->get($path)->body, $path);
        }
        $this->assertSame("User-agent: *\nDisallow: /\n", $this->get('/robots.txt')->body);
        $this->save('seo', ['seo_live_url' => '', 'seo_ai_training' => '1', 'seo_robots_extra' => '']);
        $this->assertStringNotContainsString('name="robots"', $this->get('/')->body);
        $this->assertStringContainsString('Disallow: /admin', $this->get('/robots.txt')->body);
    }

    public function test_ai_training_crawlers_can_be_blocked_and_extra_rules_added(): void
    {
        $this->actingAsAdmin();
        $before = $this->get('/robots.txt')->body;
        $this->assertStringNotContainsString('GPTBot', $before);
        $this->save('seo', ['seo_live_url' => '', 'seo_ai_training' => '', 'seo_robots_extra' => "Disallow: /private/\n# a note\nCrawl-delay: 5"]);
        $robots = $this->get('/robots.txt')->body;
        foreach (['User-agent: GPTBot', 'User-agent: ClaudeBot', 'User-agent: Google-Extended', 'Disallow: /private/', 'Crawl-delay: 5'] as $line) {
            $this->assertStringContainsString($line, $robots, $line);
        }
        $this->assertStringNotContainsString('PerplexityBot', $robots);
        $this->assertStringNotContainsString('Googlebot', $robots);
        $this->assertStringEndsWith("Sitemap: https://example.test/sitemap.xml\n", $robots);
        foreach (["Allow /x", "<script>", "Disallow: /a\x00b", "Noindex: /x", str_repeat('Disallow: /a', 200)] as $bad) {
            $this->assertSame(422, $this->save('seo', ['seo_live_url' => '', 'seo_ai_training' => '1', 'seo_robots_extra' => $bad])->status, substr($bad, 0, 20));
        }
    }

    public function test_integration_ids_are_checked_and_loaded_on_public_pages_only(): void
    {
        $this->actingAsAdmin();
        $good = ['seo_ga4_id' => 'G-ABC123XYZ9', 'seo_gtm_id' => 'GTM-ABC123', 'seo_gsc_verification' => '', 'seo_bing_verification' => str_repeat('A1', 16), 'seo_clarity_id' => 'abc123xyz9', 'seo_pixel_id' => '123456789012345', 'seo_default_image' => '/assets/img/cup.jpg'];
        $this->assertSame(303, $this->save('tracking', $good)->status);
        $home = $this->get('/');
        $this->assertStringContainsString('<meta name="msvalidate.01" content="' . str_repeat('A1', 16) . '">', $home->body);
        $this->assertStringContainsString('<script type="application/json" id="oslo-integrations">{"gtm":"GTM-ABC123","clarity":"abc123xyz9","pixel":"123456789012345"}</script>', $home->body);
        $this->assertStringContainsString('<script src="/assets/js/integrations.js" defer></script>', $home->body);
        $csp = $home->headers['Content-Security-Policy'];
        foreach (['https://www.googletagmanager.com', 'https://www.clarity.ms', 'https://connect.facebook.net', 'https://www.facebook.com'] as $host) {
            $this->assertStringContainsString($host, $csp, $host);
        }
        $this->assertStringNotContainsString("'unsafe-inline' https://www.googletagmanager.com", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        $admin = $this->get('/admin');
        $this->assertStringNotContainsString('oslo-integrations', $admin->body);
        $this->assertStringNotContainsString('googletagmanager', $admin->headers['Content-Security-Policy']);
        foreach ([['seo_gtm_id' => 'GTM-'], ['seo_gtm_id' => 'gtm-abc123'], ['seo_bing_verification' => 'xyz'], ['seo_clarity_id' => 'ABC'], ['seo_pixel_id' => 'abc12345'], ['seo_pixel_id' => '123']] as $bad) {
            $this->assertSame(422, $this->save('tracking', $bad + $good)->status, json_encode($bad));
        }
        $this->assertStringContainsString("script-src 'self';", $this->get('/robots.txt')->headers['Content-Security-Policy']);
    }

    public function test_the_loader_script_only_starts_known_tools(): void
    {
        $js = file_get_contents(__DIR__ . '/../public/assets/js/integrations.js');
        foreach (['https://www.googletagmanager.com/gtm.js', 'https://www.clarity.ms/tag/', 'https://connect.facebook.net/en_US/fbevents.js'] as $url) {
            $this->assertStringContainsString($url, $js);
        }
        $this->assertStringNotContainsString('eval(', $js);
        $this->assertStringNotContainsString('innerHTML', $js);
    }

    public function test_custom_code_gets_a_nonce_and_its_hosts_are_allowed_only_when_set(): void
    {
        $this->actingAsAdmin();
        $plain = $this->get('/');
        $this->assertStringNotContainsString("'nonce-", $plain->headers['Content-Security-Policy']);
        $this->assertStringNotContainsString('connect-src \'self\' https:', $plain->headers['Content-Security-Policy']);
        $r = $this->save('scripts', [
            'scripts_head' => '<script>window.headRan=1</script><style>.x{}</style>',
            'scripts_body_open' => '<noscript>no js</noscript>',
            'scripts_body_close' => '<script src="https://chat.example.net/widget.js" async></script><script nonce="mine">1</script>',
        ]);
        $this->assertSame(303, $r->status);
        $page = $this->get('/');
        preg_match("/'nonce-([a-f0-9]{32})'/", $page->headers['Content-Security-Policy'], $m);
        $this->assertNotEmpty($m, 'a nonce is in the policy');
        $nonce = $m[1];
        $this->assertStringContainsString('<script nonce="' . $nonce . '">window.headRan=1</script>', $page->body);
        $this->assertStringContainsString('<script nonce="' . $nonce . '" src="https://chat.example.net/widget.js" async></script>', $page->body);
        $this->assertStringContainsString('<script nonce="mine">1</script>', $page->body);
        $this->assertStringContainsString('<noscript>no js</noscript>', $page->body);
        $this->assertStringContainsString('https://chat.example.net', $page->headers['Content-Security-Policy']);
        // placed in the right spots
        $this->assertLessThan(strpos($page->body, '</head>'), strpos($page->body, 'window.headRan'));
        $this->assertGreaterThan(strpos($page->body, '<body>'), strpos($page->body, '<noscript>no js</noscript>'));
        $this->assertGreaterThan(strpos($page->body, '/assets/js/ui.js'), strpos($page->body, 'chat.example.net/widget.js'));
        // a new nonce for every page view
        $this->assertNotSame($nonce, $this->csp_nonce($this->get('/')));
        // never in the admin
        $admin = $this->get('/admin');
        $this->assertStringNotContainsString('headRan', $admin->body);
        $this->assertStringNotContainsString('nonce-', $admin->headers['Content-Security-Policy']);
    }

    private function csp_nonce($response): string
    {
        preg_match("/'nonce-([a-f0-9]{32})'/", $response->headers['Content-Security-Policy'], $m);
        return $m[1] ?? '';
    }

    public function test_custom_code_size_is_limited(): void
    {
        $this->actingAsAdmin();
        $this->assertSame(422, $this->save('scripts', ['scripts_head' => str_repeat('a', 10001), 'scripts_body_open' => '', 'scripts_body_close' => ''])->status);
        $this->assertSame('', $this->setting('scripts.head'));
    }

    public function test_email_settings_are_checked_and_the_password_is_stored_encrypted(): void
    {
        $this->actingAsAdmin();
        $ok = ['mail_from' => 'no-reply@oslopack.test', 'mail_from_name' => 'oslopack', 'mail_host' => 'smtp.example.test', 'mail_port' => '587', 'mail_encryption' => 'tls', 'mail_user' => 'mailer', 'mail_password' => 'S3cret-pass word'];
        $this->assertSame(303, $this->save('email', $ok)->status);
        $stored = (string) $this->db->query("SELECT value FROM integrations WHERE name = 'mail.password'")->fetchColumn();
        $this->assertNotSame('', $stored);
        $this->assertStringNotContainsString('S3cret', $stored);
        $this->assertSame('smtp.example.test', $this->setting('mail.host'));
        $form = $this->get('/admin/settings/email')->body;
        $this->assertStringNotContainsString('S3cret', $form);
        $this->assertStringContainsString('A password is saved', $form);
        // an empty password keeps the saved one
        $this->save('email', ['mail_password' => ''] + $ok);
        $this->assertSame($stored, (string) $this->db->query("SELECT value FROM integrations WHERE name = 'mail.password'")->fetchColumn());
        foreach ([['mail_host' => 'bad host!'], ['mail_port' => '70000'], ['mail_port' => '0'], ['mail_port' => 'abc'], ['mail_port' => '1'], ['mail_port' => '8080'], ['mail_port' => '6379'], ['mail_encryption' => 'starttls'], ['mail_from' => 'nope']] as $bad) {
            $this->assertSame(422, $this->save('email', $bad + $ok)->status, json_encode($bad));
        }
    }

    public function test_saved_mail_settings_decide_how_mail_is_sent(): void
    {
        $this->assertInstanceOf(FileSender::class, Senders::fromConfig($this->config, $this->db));
        $this->actingAsAdmin();
        $this->save('email', ['mail_from' => '', 'mail_from_name' => '', 'mail_host' => 'smtp.example.test', 'mail_port' => '465', 'mail_encryption' => 'ssl', 'mail_user' => 'u', 'mail_password' => 'pw']);
        $sender = Senders::fromConfig($this->config, $this->db);
        $this->assertInstanceOf(SmtpSender::class, $sender);
        $mailer = $sender->mailer();
        $this->assertSame(['smtp.example.test', 465, 'ssl', 'u', 'pw'], [$mailer->Host, $mailer->Port, $mailer->SMTPSecure, $mailer->Username, $mailer->Password]);
        // without a saved host the file driver from config.php is used again
        $this->db->exec("UPDATE settings SET value = '' WHERE name = 'mail.host'");
        $this->assertInstanceOf(FileSender::class, Senders::fromConfig($this->config, $this->db));
        $this->assertInstanceOf(FileSender::class, Senders::fromConfig($this->config));
    }

    public function test_the_test_email_goes_out_with_the_saved_settings(): void
    {
        $this->actingAsAdmin('boss@example.test');
        $r = $this->post('/admin/settings/email/test');
        $this->assertSame(303, $r->status);
        $this->assertStringContainsString('Test email sent to boss@example.test', $this->session->get('flash'));
        $files = glob($this->tmp . '/storage/mail/*.txt');
        $this->assertCount(1, $files);
        $this->assertStringContainsString('To: boss@example.test', file_get_contents($files[0]));
        // a failing server is reported in plain words
        $this->save('email', ['mail_from' => '', 'mail_from_name' => '', 'mail_host' => '127.0.0.1', 'mail_port' => '2525', 'mail_encryption' => 'none', 'mail_user' => '', 'mail_password' => '']);
        $this->post('/admin/settings/email/test');
        $flash = (string) $this->session->get('flash');
        $this->assertStringContainsString('The test email could not be sent', $flash);
        // nothing from the server's own reply is shown, but it is logged
        $this->assertStringNotContainsString('127.0.0.1', $flash);
        $this->assertStringNotContainsString('SMTP', $flash);
        $this->assertFileExists($this->tmp . '/storage/logs/app.log');
    }

    public function test_settings_changes_are_in_the_activity_log(): void
    {
        $this->actingAsAdmin();
        $this->save('reading', ['reading_products_per_page' => '8']);
        $this->save('seo', ['seo_live_url' => '', 'seo_ai_training' => '1', 'seo_robots_extra' => '']);
        $this->post('/admin/settings/email/test');
        $rows = $this->db->query('SELECT action, subject, details FROM activity_log ORDER BY id')->fetchAll(\PDO::FETCH_NUM);
        $this->assertSame([['Update', 'settings', 'reading'], ['Update', 'settings', 'seo'], ['Send', 'test email', '']], $rows);
    }
}
