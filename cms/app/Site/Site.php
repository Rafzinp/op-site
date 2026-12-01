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
        $app->view->share('s', (new Settings($app->db))->all());
        return Response::html($app->view->page($template, $data, $meta + ['search' => true, 'home' => false]), $status);
    }
}
