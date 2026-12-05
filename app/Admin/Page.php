<?php
namespace Oslo\Admin;

use Oslo\Http\App;
use Oslo\Http\Response;
use Oslo\Security\AdminAuth;
use Oslo\Security\Permissions;

final class Page
{
    /** Sidebar, in the approved grouping. An item is listed only once its screen exists. */
    public const MENU = [
        'Overview' => ['/admin' => ['Dashboard', 'dashboard']],
        'Content' => ['/admin/pages' => ['Pages', 'pages'], '/admin/products' => ['Products', 'products'], '/admin/categories' => ['Product categories', 'categories'], '/admin/lookups' => ['Materials & types', 'tag']],
        'Inbox & media' => ['/admin/enquiries' => ['Enquiries', 'enquiries'], '/admin/quotes' => ['Quote requests', 'quotes'], '/admin/messages' => ['Contact messages', 'messages'], '/admin/media' => ['Media library', 'media']],
        'Appearance' => ['/admin/menus' => ['Menus', 'menus'], '/admin/social' => ['Social links', 'share'], '/admin/announcement' => ['Header & announcement', 'announcement']],
        'SEO & insights' => [
            '/admin/seo' => ['Page SEO', 'search'], '/admin/analytics' => ['Analytics', 'analytics'], '/admin/search-console' => ['Search Console', 'search'],
            '/admin/redirects' => ['Redirects', 'redirects'], '/admin/schema' => ['Schema', 'schema'], '/admin/google' => ['Google connection', 'google'],
        ],
        'Administration' => ['/admin/account' => ['My account', 'account'], '/admin/users' => ['Users', 'users'], '/admin/roles' => ['Roles & permissions', 'shield'], '/admin/settings' => ['Settings', 'settings'], '/admin/activity' => ['Activity log', 'activity']],
    ];

    public static function render(App $app, string $template, array $data, string $title, int $status = 200): Response
    {
        $flash = $app->session->get('flash');
        $app->session->remove('flash');
        $user = (new AdminAuth($app))->user();
        $app->view->share('can', static fn (string $need): bool => $user !== null && Permissions::userCan($user, $need));
        $body = $app->view->render("admin/$template", $data);
        $response = Response::html($app->view->render('admin/layout', [
            'title' => $title, 'content' => $body, 'flash' => $flash, 'user' => $user, 'menu' => self::visibleMenu($user), 'path' => $app->path,
        ]), $status);
        $response->headers['Cache-Control'] = 'no-store';
        $response->headers['X-Robots-Tag'] = 'noindex';
        return $response;
    }

    /** Only the menu items this person's role opens; a group with nothing left disappears. */
    public static function visibleMenu(?array $user): array
    {
        $menu = [];
        foreach (self::MENU as $group => $items) {
            $kept = $user === null ? [] : array_filter($items, static fn (string $href): bool => Permissions::allows($user, 'GET', $href), ARRAY_FILTER_USE_KEY);
            if ($kept) {
                $menu[$group] = $kept;
            }
        }
        return $menu;
    }

    public static function done(App $app, string $message, string $to): Response
    {
        $app->session->set('flash', $message);
        return Response::redirect($to, 303);
    }
}
