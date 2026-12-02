<?php
namespace Oslo\Admin;

use Oslo\Http\App;
use Oslo\Http\Response;
use Oslo\Security\AdminAuth;

final class Page
{
    /** Sidebar, in the approved grouping. An item is listed only once its screen exists. */
    public const MENU = [
        'Overview' => ['/admin' => ['Dashboard', 'dashboard']],
        'Content' => ['/admin/pages' => ['Pages', 'pages'], '/admin/products' => ['Products', 'products'], '/admin/categories' => ['Product categories', 'categories'], '/admin/lookups' => ['Materials & types', 'tag']],
        'Inbox & media' => ['/admin/enquiries' => ['Enquiries', 'enquiries'], '/admin/quotes' => ['Quote requests', 'quotes'], '/admin/messages' => ['Contact messages', 'messages'], '/admin/media' => ['Media library', 'media']],
        'Appearance' => ['/admin/menus' => ['Menus', 'menus'], '/admin/announcement' => ['Header & announcement', 'announcement']],
        'SEO & insights' => [
            '/admin/seo' => ['Page SEO', 'search'], '/admin/analytics' => ['Analytics', 'analytics'], '/admin/search-console' => ['Search Console', 'search'],
            '/admin/redirects' => ['Redirects', 'redirects'], '/admin/schema' => ['Schema', 'schema'], '/admin/google' => ['Google connection', 'google'],
        ],
        'Administration' => ['/admin/account' => ['My account', 'account'], '/admin/users' => ['Users', 'users'], '/admin/settings' => ['Settings', 'settings'], '/admin/activity' => ['Activity log', 'activity']],
    ];

    public static function render(App $app, string $template, array $data, string $title, int $status = 200): Response
    {
        $flash = $app->session->get('flash');
        $app->session->remove('flash');
        $body = $app->view->render("admin/$template", $data);
        $response = Response::html($app->view->render('admin/layout', [
            'title' => $title, 'content' => $body, 'flash' => $flash, 'user' => (new AdminAuth($app))->user(), 'menu' => self::MENU, 'path' => $app->path,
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
