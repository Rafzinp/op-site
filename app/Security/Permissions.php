<?php
namespace Oslo\Security;

/**
 * What each admin address needs. Every address under /admin is listed here or needs an administrator,
 * so a screen added later and forgotten here is closed, not open.
 */
final class Permissions
{
    /** capability => [label, group]. Administrators have all of them, always. */
    public const CAPABILITIES = [
        'edit_pages' => ['Add and edit pages, including their text', 'Content'],
        'manage_products' => ['Manage products, categories, materials and types', 'Content'],
        'upload_files' => ['Upload and browse files in the media library', 'Content'],
        'manage_media' => ['Delete media files', 'Content'],
        'manage_menus' => ['Edit menus, social links and the announcement bar', 'Appearance'],
        'manage_seo' => ['Manage SEO: page SEO, schema and redirects', 'SEO and insights'],
        'view_analytics' => ['View Analytics and Search Console', 'SEO and insights'],
        'manage_enquiries' => ['View and manage enquiries: quote requests and messages', 'Inbox'],
        'view_activity' => ['View the activity log', 'Administration'],
        'manage_users' => ['Manage users and their roles (not administrators)', 'Administration'],
        'manage_options' => ['Change site settings: integrations, scripts, email and Google', 'Administration'],
    ];

    /** [method or null for any, address pattern, what it needs]. The first match wins. */
    private const RULES = [
        [null, '#^/admin$#', 'any'],
        [null, '#^/admin/(account|login|logout|forgot|set-password)(/|$)#', 'any'],
        // any segment: the router accepts "1abc" as an id, so the rule must not be narrower than the router
        ['POST', '#^/admin/media/[^/]+/delete$#', 'manage_media'],
        [null, '#^/admin/media(/|$)#', 'upload_files'],
        [null, '#^/admin/(pages|page-content|sections|preview)(/|$)#', 'edit_pages'],
        [null, '#^/admin/(products|categories|lookups)(/|$)#', 'manage_products'],
        [null, '#^/admin/(enquiries|quotes|messages|mail)(/|$)#', 'manage_enquiries'],
        [null, '#^/admin/(menus|announcement|social)(/|$)#', 'manage_menus'],
        [null, '#^/admin/(seo|schema|redirects)(/|$)#', 'manage_seo'],
        [null, '#^/admin/(analytics|search-console)(/|$)#', 'view_analytics'],
        [null, '#^/admin/activity(/|$)#', 'view_activity'],
        [null, '#^/admin/users(/|$)#', 'manage_users'],
        [null, '#^/admin/(settings|business|tracking|google)(/|$)#', 'manage_options'],
    ];

    /** @return string a capability, "any" (every signed-in admin) or "admin" (administrators only) */
    public static function required(string $method, string $path): string
    {
        $path = rtrim($path, '/') ?: '/';
        foreach (self::RULES as [$only, $pattern, $needs]) {
            if (($only === null || $only === strtoupper($method)) && preg_match($pattern, $path)) {
                return $needs;
            }
        }
        return 'admin';
    }

    /** @param array<string,mixed> $user an admin as returned by Admins::find */
    public static function userCan(array $user, string $need): bool
    {
        if (!empty($user['is_admin'])) {
            return true;
        }
        return $need === 'any' || ($need !== 'admin' && in_array($need, $user['caps'] ?? [], true));
    }

    public static function allows(array $user, string $method, string $path): bool
    {
        return self::userCan($user, self::required($method, $path));
    }
}
