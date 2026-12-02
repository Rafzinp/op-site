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
        $meta = Seo::apply($app, $meta + ['search' => true, 'home' => false], $s);
        $response = Response::html($app->view->page($template, $data, $meta), $status);
        if (!empty($meta['ga4'])) {
            // Google Analytics needs its own script and reporting addresses
            $response->headers['Content-Security-Policy'] = App::csp(true);
        }
        return $response;
    }
}
