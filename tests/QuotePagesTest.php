<?php
namespace Oslo\Tests;

final class QuotePagesTest extends TestCase
{
    public function test_quote_pages_carry_no_sample_or_demo_content(): void
    {
        foreach (['/request-for-quote.html', '/thank-you.html'] as $path) {
            $body = $this->get($path)->body;
            foreach (['QAR 3,468', 'Demo form', 'Track my request', 'sent a copy to your email', "location.href='thank-you.html'"] as $banned) {
                $this->assertStringNotContainsString($banned, $body, "$path: $banned");
            }
        }
    }

    public function test_form_has_the_fields_the_server_expects(): void
    {
        $body = $this->get('/request-for-quote.html')->body;
        foreach (['id="quote-form"', 'name="area"', 'name="website"', 'name="source" value="form"', 'name="artwork"', 'quote-form.js'] as $needed) {
            $this->assertStringContainsString($needed, $body);
        }
    }

    public function test_every_page_gives_the_drawer_its_form_stamp(): void
    {
        $this->assertMatchesRegularExpression('/<meta name="form-stamp" content="\d+\.[a-f0-9]{64}">/', $this->get('/')->body);
    }

    public function test_drawer_has_no_built_in_catalogue_or_invented_references(): void
    {
        $js = file_get_contents(__DIR__ . '/../public/assets/js/request-drawer.js');
        foreach (['Paper cup 8 oz', 'Math.random', 'demo: nothing is sent', 'quotes-history'] as $banned) {
            $this->assertStringNotContainsString($banned, $js);
        }
        $this->assertStringContainsString('/api/quote', $js);
        $this->assertStringContainsString('Add your email to track this request', $js);
    }
}
