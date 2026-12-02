<?php
namespace Oslo\Admin;

use Oslo\Data\Menus;
use Oslo\Http\App;
use Oslo\Http\Request;
use Oslo\Http\Response;

/** Edit the links in the header and footer of the website. */
final class MenusController
{
    public static function routes(App $app): void
    {
        $r = $app->router;
        $r->get('/admin/menus', function (App $a, Request $q) {
            $menu = array_key_exists($q->param('menu'), Menus::MENUS) ? $q->param('menu') : 'main';
            return self::show($a, $menu, self::rowsFor((new Menus($a->db))->all()[$menu]));
        });
        $r->post('/admin/menus', self::save(...));
        $r->post('/admin/menus/reset', function (App $a, Request $q) {
            $menu = $q->input('menu');
            if (!isset(Menus::MENUS[$menu])) {
                return $a->error($q, 404, 'Page not found.');
            }
            (new Menus($a->db))->reset($menu);
            return Page::done($a, 'The default links are back.', '/admin/menus?menu=' . $menu);
        });
    }

    /** @return list<array{label: string, url: string, level: int}> */
    private static function rowsFor(array $items): array
    {
        $rows = [];
        foreach ($items as $item) {
            $rows[] = ['label' => $item['label'], 'url' => $item['url'], 'level' => 0];
            foreach ($item['children'] as $child) {
                $rows[] = ['label' => $child['label'], 'url' => $child['url'], 'level' => 1];
            }
        }
        return $rows;
    }

    private static function show(App $app, string $menu, array $rows, array $errors = [], int $status = 200): Response
    {
        return Page::render($app, 'menus', ['menu' => $menu, 'info' => Menus::MENUS[$menu], 'rows' => $rows, 'errors' => $errors], 'Menus', $status);
    }

    private static function save(App $app, Request $req): Response
    {
        $menu = $req->input('menu');
        if (!isset(Menus::MENUS[$menu])) {
            return $app->error($req, 404, 'Page not found.');
        }
        $allowSub = Menus::MENUS[$menu][2];
        $labels = (array) ($req->post['label'] ?? []);
        $urls = (array) ($req->post['url'] ?? []);
        $levels = (array) ($req->post['level'] ?? []);
        $rows = [];
        $errors = [];
        foreach (array_keys($labels) as $i) {
            $label = is_string($labels[$i] ?? null) ? trim($labels[$i]) : '';
            $url = is_string($urls[$i] ?? null) ? trim($urls[$i]) : '';
            if ($label === '' && $url === '') {
                continue;   // a blank row is how a link is removed
            }
            $rows[$i] = ['label' => $label, 'url' => $url, 'level' => ($levels[$i] ?? '0') === '1' ? 1 : 0];
        }
        if (count($rows) > Menus::MAX_ITEMS) {
            $errors['form'] = 'A menu can have up to ' . Menus::MAX_ITEMS . ' links.';
        }
        $tree = [];
        $first = true;
        foreach ($rows as $i => $row) {
            if ($row['label'] === '' || mb_strlen($row['label']) > 80) {
                $errors[$i] = $row['label'] === '' ? 'Add a label for this link.' : 'Use 80 characters or fewer for the label.';
            } elseif ($row['level'] === 1 && !$allowSub) {
                $errors[$i] = 'This menu has no sub-items. Make it a top-level link.';
            } elseif ($row['level'] === 1 && $first) {
                $errors[$i] = 'The first link cannot be a sub-item.';
            } elseif ($row['url'] !== '' && !Menus::validUrl($row['url'])) {
                $errors[$i] = 'Use a page such as /products.html, a full https:// address, a mailto: or tel: link, or #place-on-page.';
            }
            if ($row['level'] === 0) {
                $tree[] = [$row['label'], $row['url'], [], $i];
            } elseif ($tree) {
                $tree[array_key_last($tree)][2][] = [$row['label'], $row['url'], $i];
            }
            $first = false;
        }
        foreach ($tree as [$label, $url, $kids, $i]) {
            if ($url === '' && !$kids && !isset($errors[$i])) {
                $errors[$i] = 'Add an address, or add sub-items under this heading.';
            }
            if ($url === '' && $kids && !$allowSub) {
                $errors[$i] ??= 'Add an address for this link.';
            }
            foreach ($kids as [$kidLabel, $kidUrl, $j]) {
                if ($kidUrl === '' && !isset($errors[$j])) {
                    $errors[$j] = 'A sub-item needs an address.';
                }
            }
        }
        if ($errors) {
            return self::show($app, $menu, array_values($rows), self::reindex($errors, $rows), 422);
        }
        (new Menus($app->db))->replace($menu, array_map(static fn (array $t): array => [$t[0], $t[1], array_map(static fn (array $k): array => [$k[0], $k[1]], $t[2])], $tree));
        return Page::done($app, 'Saved. The website shows the change now.', '/admin/menus?menu=' . $menu);
    }

    /** Errors are keyed by the posted row number; the form shows only the non-blank rows, so the numbers move down. */
    private static function reindex(array $errors, array $rows): array
    {
        $out = [];
        $position = array_flip(array_keys($rows));
        foreach ($errors as $key => $message) {
            $out[$key === 'form' ? 'form' : ($position[$key] ?? 'form')] = $message;
        }
        return $out;
    }
}
