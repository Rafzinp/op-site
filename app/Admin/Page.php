<?php
namespace Oslo\Admin;

use Oslo\Http\App;
use Oslo\Http\Response;
use Oslo\Security\AdminAuth;

final class Page
{
    /** Sidebar, in the approved grouping. An item is listed only once its screen exists. */
    public const MENU = [
        'Overview' => ['/admin' => 'Dashboard'],
        'Collections' => ['/admin/products' => 'Products', '/admin/categories' => 'Product categories', '/admin/lookups' => 'Materials & types'],
        'Inbox' => ['/admin/quotes' => 'Quote requests', '/admin/messages' => 'Contact messages'],
        'Appearance' => ['/admin/announcement' => 'Header & announcement'],
        'SEO' => ['/admin/seo' => 'Page SEO', '/admin/schema' => 'Schema', '/admin/redirects' => 'Redirects', '/admin/analytics' => 'Analytics', '/admin/search-console' => 'Search Console', '/admin/tracking' => 'Tracking & verification', '/admin/google' => 'Google connection'],
        'Administration' => ['/admin/account' => 'My account', '/admin/users' => 'Users', '/admin/business' => 'Business settings', '/admin/activity' => 'Activity log'],
    ];

    public static function render(App $app, string $template, array $data, string $title, int $status = 200): Response
    {
        $flash = $app->session->get('flash');
        $app->session->remove('flash');
        $body = $app->view->render("admin/$template", $data);
        $response = Response::html($app->view->render('admin/layout', [
            'title' => $title, 'content' => $body, 'flash' => $flash, 'user' => (new AdminAuth($app))->user(), 'menu' => self::MENU,
        ]), $status);
        $response->headers['Cache-Control'] = 'no-store';
        $response->headers['X-Robots-Tag'] = 'noindex';
        return $response;
    }

    public static function done(App $app, string $message, string $to): Response
    {
        $app->session->set('flash', $message);
        return Response::redirect($to, 303);
    }
}
