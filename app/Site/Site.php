<?php
namespace Oslo\Site;

use Oslo\Data\Settings;
use Oslo\Http\App;
use Oslo\Http\Response;

/** Renders a public page: shared settings, layout, header and footer. */
final class Site
{
    public static function render(App $app, string $template, array $data, array $meta, int $status = 200): Response
    {
        $s = (new Settings($app->db))->all();
        $app->view->share('s', $s);
        $app->view->share('menus', (new \Oslo\Data\Menus($app->db))->all());
        $app->view->share('socials', (new \Oslo\Data\SocialLinks($app->db))->enabled());
        $meta = Seo::apply($app, $meta + ['search' => true, 'home' => false], $s);
        if (isset($meta['path']) && isset(Seo::pages()[$meta['path']])) {
            $text = $app->preview['text'] ?? (new \Oslo\Data\PageContent($app->db))->get($meta['path']);
            $meta['intro_html'] = Content::html($text['intro']);
            $meta['extra_html'] = Content::html($text['extra']);
        }
        if (isset($meta['path'])) {
            $sections = $app->preview['sections'] ?? (new \Oslo\Data\PageSections($app->db))->all($meta['path']);
            $builtIn = isset(Seo::pages()[$meta['path']]);
            if ($meta['path'] === '/index.html') {
                // the home page places all its blocks and sections itself
                $data['blocks'] = $sections ?: Sections::homeDefaults();
                $sections = [];
                $meta['has_sections'] = true;
            }
            $meta['top_html'] = $builtIn ? Sections::html($app->view, $sections, 'top') : '';
            $meta['bottom_html'] = Sections::html($app->view, $sections, $builtIn ? 'bottom' : null);
        }
        if ($app->preview !== null) {
            $meta = ['preview' => true, 'robots' => 'noindex,nofollow', 'ga4' => '', 'gtm' => '', 'clarity' => '', 'pixel' => ''] + array_diff_key($meta, array_flip(['robots', 'ga4', 'gtm', 'clarity', 'pixel']));
            $s['scripts.head'] = $s['scripts.body_open'] = $s['scripts.body_close'] = '';
        }
        $features = array_filter(['ga4' => !empty($meta['ga4']), 'gtm' => !empty($meta['gtm']), 'clarity' => !empty($meta['clarity']), 'pixel' => !empty($meta['pixel'])]);
        $integrations = array_filter(['gtm' => $meta['gtm'] ?? '', 'clarity' => $meta['clarity'] ?? '', 'pixel' => $meta['pixel'] ?? '']);
        // custom code from the admin runs with a one-time nonce, and the sites it loads scripts from are allowed
        $custom = ['scripts_head' => $s['scripts.head'] ?? '', 'scripts_body_open' => $s['scripts.body_open'] ?? '', 'scripts_body_close' => $s['scripts.body_close'] ?? ''];
        if (array_filter($custom, static fn ($c) => trim($c) !== '')) {
            $nonce = bin2hex(random_bytes(16));
            $hosts = [];
            foreach ($custom as $key => $code) {
                if (preg_match_all('#<script\b[^>]*\bsrc=["\']https://([a-z0-9.*-]+(?::\d+)?)#i', $code, $m)) {
                    array_push($hosts, ...$m[1]);
                }
                $custom[$key] = preg_replace('/<script\b(?![^>]*\bnonce=)/i', '<script nonce="' . $nonce . '"', $code);
            }
            $features['nonce'] = $nonce;
            $features['hosts'] = array_values(array_unique($hosts));
        }
        $meta['integrations'] = $integrations;
        $response = Response::html($app->view->page($template, $data, $meta + $custom), $status);
        if ($app->preview !== null) {
            $response->headers['Cache-Control'] = 'no-store';
        }
        if ($features) {
            $response->headers['Content-Security-Policy'] = App::csp($features);
        }
        return $response;
    }
}
