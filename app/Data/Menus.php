<?php
namespace Oslo\Data;

use Oslo\Db;
use PDO;

/** The links in the header and footer of the website, as lists the admin can edit. */
final class Menus
{
    public const MENUS = [
        'topbar' => ['Top bar links', 'Links in the bar at the very top of the page on a computer. Sub-items are not shown here.', false],
        'main' => ['Main navigation', 'The links next to the logo on a computer. A link with sub-items gets a dropdown.', true],
        'mobile' => ['Mobile menu', 'The menu that opens on a phone. A link with sub-items becomes a group that opens and closes.', true],
        'footer' => ['Footer links', 'Each top-level item is a column heading; its sub-items are the links under it.', true],
        'bottom' => ['Bottom links', 'The small links in the last line of the footer. Sub-items are not shown here.', false],
    ];
    public const MAX_ITEMS = 60;
    /** The links the website came with: label, address and sub-items. */
    public const DEFAULTS = [
        'topbar' => [['Industries', '/industries.html', []], ['Bulk deals', '/request-for-quote.html', []], ['Blog', '/blog.html', []]],
        'main' => [['Shop', '/products.html', []], ['Industries', '/industries.html', []], ['Custom printing', '/request-for-quote.html', []], ['Company', '/about.html', []], ['Resources', '/blog.html', []], ['Contact us', '/contact.html', []]],
        'mobile' => [['Shop', '/products.html', []], ['Industries', '', [['All industries', '/industries.html'], ['Cafés & Coffee', '/industries/cafes.html'], ['Takeaway & Restaurants', '/industries/restaurants.html'], ['Hotels & Caterers', '/industries/hotels.html']]], ['Custom printing', '/request-for-quote.html', []], ['Company', '/about.html', []], ['Resources', '/blog.html', []], ['Contact us', '/contact.html', []]],
        'footer' => [['Shop', '', [['Eco bagasse', '/products.html'], ['Kraft products', '/products.html'], ['Paper cups', '/products.html'], ['Microwavable', '/products.html'], ['Plastic & clear cups', '/products.html'], ['Aluminium', '/products.html']]], ['Industries', '', [['Cafés & Coffee', '/industries/cafes.html'], ['Takeaway & Restaurants', '/industries/restaurants.html'], ['Hotels', '/industries/hotels.html'], ['All industries', '/industries.html']]], ['Company', '', [['About us', '/about.html'], ['Blog', '/blog.html'], ['Reviews', '/reviews.html'], ['Certifications', '/faqs.html'], ['Contact us', '/contact.html']]], ['Help', '', [['Delivery areas', '/shipping-policy.html'], ['How quotes work', '/request-for-quote.html'], ['Payment & LPO', '/faqs.html'], ['Returns', '/refund-policy.html'], ['Contact us', '/contact.html']]]],
        'bottom' => [['Terms & Conditions', '/terms.html', []], ['Shipping', '/shipping-policy.html', []], ['Refunds', '/refund-policy.html', []], ['Privacy Policy', '/privacy-policy.html', []]],
    ];

    public function __construct(private PDO $db) {}

    /** @return array<string, list<array{id: int, label: string, url: string, children: list<array{id: int, label: string, url: string}>}>> */
    public function all(): array
    {
        $menus = array_fill_keys(array_keys(self::MENUS), []);
        $children = [];
        foreach ($this->db->query('SELECT id, menu, parent_id, label, url FROM menu_items ORDER BY menu, sort, id')->fetchAll() as $row) {
            if ($row['parent_id'] === null) {
                $menus[$row['menu']][(int) $row['id']] = ['id' => (int) $row['id'], 'label' => $row['label'], 'url' => $row['url'], 'children' => []];
            } else {
                $children[] = $row;
            }
        }
        foreach ($children as $row) {
            if (isset($menus[$row['menu']][(int) $row['parent_id']])) {
                $menus[$row['menu']][(int) $row['parent_id']]['children'][] = ['id' => (int) $row['id'], 'label' => $row['label'], 'url' => $row['url']];
            }
        }
        return array_map('array_values', $menus);
    }

    /** @param list<array{0: string, 1: string, 2: list<array{0: string, 1: string}>}> $items label, address, sub-items */
    public function replace(string $menu, array $items): void
    {
        if (!isset(self::MENUS[$menu])) {
            throw new \InvalidArgumentException('Unknown menu.');
        }
        $own = !$this->db->inTransaction();
        $own && $this->db->beginTransaction();
        try {
            Db::run($this->db, 'DELETE FROM menu_items WHERE menu = ?', [$menu]);
            foreach (array_values($items) as $i => [$label, $url, $kids]) {
                Db::run($this->db, 'INSERT INTO menu_items (menu, parent_id, sort, label, url) VALUES (?, NULL, ?, ?, ?)', [$menu, $i + 1, $label, $url]);
                $parent = (int) $this->db->lastInsertId();
                foreach (array_values($kids) as $j => [$kidLabel, $kidUrl]) {
                    Db::run($this->db, 'INSERT INTO menu_items (menu, parent_id, sort, label, url) VALUES (?, ?, ?, ?, ?)', [$menu, $parent, $j + 1, $kidLabel, $kidUrl]);
                }
            }
            $own && $this->db->commit();
        } catch (\Throwable $e) {
            $own && $this->db->rollBack();
            throw $e;
        }
    }

    public function reset(string $menu): void
    {
        $this->replace($menu, self::DEFAULTS[$menu]);
    }

    /** An address that is safe to put in a link: a page here, a secure address, a mail or phone link, or a place on the page. */
    public static function validUrl(string $url): bool
    {
        return strlen($url) <= 300 && (bool) preg_match('#^(/(?![/\\\\])[^\s\\\\<>"\']*|https://[^\s\\\\<>"\']+|mailto:[^\s<>"\']+@[^\s<>"\']+|tel:\+?[0-9 ()-]{5,25}|\#[A-Za-z0-9_-]+)$#', $url);
    }
}
