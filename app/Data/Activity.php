<?php
namespace Oslo\Data;

use Oslo\Db;
use PDO;

/** Who did what in the admin. Entries are written after an action succeeds. */
final class Activity
{
    public const PER_PAGE = 30;

    public function __construct(private PDO $db) {}

    public function record(?int $adminId, string $name, string $action, string $subject, string $details = ''): void
    {
        Db::run($this->db, 'INSERT INTO activity_log (admin_id, admin_name, action, subject, details) VALUES (?, ?, ?, ?, ?)',
            [$adminId, mb_substr($name, 0, 80), mb_substr($action, 0, 30), mb_substr($subject, 0, 40), mb_substr($details, 0, 255)]);
        if (random_int(1, 200) === 1) {
            $this->db->exec('DELETE FROM activity_log WHERE created_at < UTC_TIMESTAMP() - INTERVAL 365 DAY');
        }
    }

    public function count(): int
    {
        return (int) $this->db->query('SELECT COUNT(*) FROM activity_log')->fetchColumn();
    }

    public function page(int $page): array
    {
        $offset = max(0, $page - 1) * self::PER_PAGE;
        return $this->db->query('SELECT * FROM activity_log ORDER BY created_at DESC, id DESC LIMIT ' . self::PER_PAGE . ' OFFSET ' . $offset)->fetchAll();
    }

    /**
     * What a successful admin form means in plain words: [action, subject, details], or null when it is not worth logging.
     * @param array<string,mixed> $post
     */
    public static function describe(string $path, array $post): ?array
    {
        $text = static fn (string $k): string => is_string($post[$k] ?? null) ? trim($post[$k]) : '';
        $rules = [
            '#^/admin/login$#' => fn () => ['Sign in', 'user', 'Signed in'],
            '#^/admin/logout$#' => fn () => ['Sign out', 'user', ''],
            '#^/admin/products/new$#' => fn () => ['Create', 'product', $text('name')],
            '#^/admin/products/(\d+)$#' => fn ($m) => ['Update', 'product', $text('name') ?: '#' . $m[1]],
            '#^/admin/products/(\d+)/delete$#' => fn ($m) => ['Delete', 'product', '#' . $m[1]],
            '#^/admin/products/(\d+)/trash$#' => fn ($m) => ['Trash', 'product', '#' . $m[1]],
            '#^/admin/products/(\d+)/restore$#' => fn ($m) => ['Restore', 'product', '#' . $m[1]],
            '#^/admin/products/(\d+)/duplicate$#' => fn ($m) => ['Copy', 'product', '#' . $m[1]],
            '#^/admin/products/bulk$#' => fn () => ['Bulk change', 'products', ucfirst($text('action')) . ' ' . count((array) ($post['ids'] ?? [])) . ' product(s)'],
            '#^/admin/categories/new$#' => fn () => ['Create', 'category', $text('name')],
            '#^/admin/categories/(\d+)$#' => fn ($m) => ['Update', 'category', $text('name') ?: '#' . $m[1]],
            '#^/admin/categories/(\d+)/delete$#' => fn ($m) => ['Delete', 'category', '#' . $m[1]],
            '#^/admin/lookups/([a-z]+)$#' => fn ($m) => ['Create', 'list item', $m[1] . ': ' . $text('name')],
            '#^/admin/lookups/([a-z]+)/(\d+)/delete$#' => fn ($m) => ['Delete', 'list item', $m[1] . ' #' . $m[2]],
            '#^/admin/quotes/(\d+)$#' => fn ($m) => ['Update', 'quote request', '#' . $m[1] . ($text('status') ? ' · ' . $text('status') : '')],
            '#^/admin/quotes/(\d+)/delete$#' => fn ($m) => ['Delete', 'quote request', '#' . $m[1]],
            '#^/admin/messages/(\d+)/read$#' => fn ($m) => ['Update', 'message', '#' . $m[1] . ' read status'],
            '#^/admin/messages/(\d+)/delete$#' => fn ($m) => ['Delete', 'message', '#' . $m[1]],
            '#^/admin/enquiries/(quote|message)/(\d+)/(archive|unarchive|replied)$#' => fn ($m) => [['archive' => 'Archive', 'unarchive' => 'Unarchive', 'replied' => 'Mark replied'][$m[3]], $m[1] === 'quote' ? 'quote request' : 'message', '#' . $m[2]],
            '#^/admin/sections$#' => fn () => in_array($text('do'), ['save', 'reset'], true) ? ['Update', 'page sections', $text('path')] : null,
            '#^/admin/page-content$#' => fn () => ['Update', 'page content', $text('path')],
            '#^/admin/pages/new$#' => fn () => ['Create', 'page', $text('title')],
            '#^/admin/pages/(\d+)$#' => fn ($m) => ['Update', 'page', $text('title') ?: '#' . $m[1]],
            '#^/admin/pages/(\d+)/(trash|restore|delete)$#' => fn ($m) => [ucfirst($m[2]), 'page', '#' . $m[1]],
            '#^/admin/roles$#' => fn () => ['Update', 'roles', ''],
            '#^/admin/roles/new$#' => fn () => ['Create', 'role', $text('name')],
            '#^/admin/roles/(\d+)/delete$#' => fn ($m) => ['Delete', 'role', '#' . $m[1]],
            '#^/admin/users/(\d+)/role$#' => fn ($m) => ['Change', 'user role', '#' . $m[1]],
            '#^/admin/menus$#' => fn () => ['Update', 'menu', $text('menu')],
            '#^/admin/menus/reset$#' => fn () => ['Reset', 'menu', $text('menu')],
            '#^/admin/social/new$#' => fn () => ['Create', 'social link', $text('url')],
            '#^/admin/social/(\d+)$#' => fn ($m) => ['Update', 'social link', $text('url') ?: '#' . $m[1]],
            '#^/admin/social/(\d+)/(toggle|delete)$#' => fn ($m) => [ucfirst($m[2]), 'social link', '#' . $m[1]],
            '#^/admin/media$#' => fn () => ['Upload', 'media', ''],
            '#^/admin/media/(\d+)/delete$#' => fn ($m) => ['Delete', 'media file', '#' . $m[1]],
            '#^/admin/mail/retry$#' => fn () => ['Retry', 'email', 'Failed emails sent again'],
            '#^/admin/users/invite$#' => fn () => ['Invite', 'user', $text('email')],
            '#^/admin/users/(\d+)/active$#' => fn ($m) => [$text('active') === '1' ? 'Enable' : 'Disable', 'user', '#' . $m[1]],
            '#^/admin/account/password$#' => fn () => ['Change', 'password', ''],
            '#^/admin/account/signout-others$#' => fn () => ['Sign out', 'other devices', ''],
            '#^/admin/(?:settings/)?(announcement|business|tracking|general|hours|footer|reading|seo|scripts|email)$#' => fn ($m) => ['Update', 'settings', $m[1]],
            '#^/admin/settings/email/test$#' => fn () => ['Send', 'test email', ''],
            '#^/admin/seo/edit$#' => fn () => ['Update', 'page SEO', $text('path')],
            '#^/admin/schema/edit$#' => fn () => ['Update', 'schema', $text('path')],
            '#^/admin/schema/settings$#' => fn () => ['Update', 'schema settings', ''],
            '#^/admin/google$#' => fn () => ['Update', 'Google connection', ''],
            '#^/admin/google/disconnect$#' => fn () => ['Remove', 'Google key', ''],
            '#^/admin/analytics/refresh$#' => fn () => ['Refresh', 'analytics', ''],
            '#^/admin/search-console/refresh$#' => fn () => ['Refresh', 'search console', ''],
            '#^/admin/redirects/new$#' => fn () => ['Create', 'redirect', $text('from') . ' → ' . $text('to')],
            '#^/admin/redirects/(\d+)/delete$#' => fn ($m) => ['Delete', 'redirect', '#' . $m[1]],
        ];
        foreach ($rules as $pattern => $make) {
            if (preg_match($pattern, $path, $m)) {
                return $make($m);
            }
        }
        return null;
    }
}
