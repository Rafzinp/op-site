<?php
namespace Oslo\Site;

use Oslo\Data\Menus;

/** The kinds of section, the fields each has, and the checks on what is typed into them. */
final class Sections
{
    public const MAX = 40;
    private const LIMITS = ['line' => 200, 'multi' => 2000, 'rich' => 20000, 'image' => 300, 'link' => 300, 'list' => 6000];

    /** type => [name, fields: key => [label, kind, columns of a list]] */
    public const TYPES = [
        'text' => ['Text', ['heading' => ['Heading', 'line'], 'body' => ['Text', 'rich']]],
        'image' => ['Image', ['image' => ['Picture', 'image'], 'alt' => ['Picture description', 'line'], 'caption' => ['Caption', 'line']]],
        'banner' => ['Banner', ['heading' => ['Heading', 'line'], 'text' => ['Text', 'multi'], 'image' => ['Picture', 'image'], 'button' => ['Button label', 'line'], 'url' => ['Button address', 'link']]],
        'cta' => ['Call to action', ['heading' => ['Heading', 'line'], 'text' => ['Text', 'multi'], 'button' => ['Button label', 'line'], 'url' => ['Button address', 'link']]],
    ];

    public static function types(string $path): array
    {
        return $path === '/index.html' ? HomeBlocks::TYPES + self::TYPES : self::TYPES;
    }

    /** The home page as the website came: every block, shown, in the original order. */
    public static function homeDefaults(): array
    {
        return array_map(static fn (string $type, array $data): array => ['type' => $type, 'place' => 'bottom', 'visible' => 1, 'data' => $data], array_keys(HomeBlocks::DEFAULTS), HomeBlocks::DEFAULTS);
    }

    public static function blank(string $type): array
    {
        return ['type' => $type, 'place' => 'bottom', 'visible' => 1, 'data' => array_fill_keys(array_keys(self::TYPES[$type][1]), '')];
    }

    /** What the editor posted, as sections with every known field present. Unknown types are kept so they can be refused. */
    public static function fromPost(string $path, mixed $posted): array
    {
        $types = self::types($path);
        $out = [];
        foreach (is_array($posted) ? array_values($posted) : [] as $row) {
            $type = is_string($row['type'] ?? null) ? $row['type'] : '';
            $data = [];
            foreach (array_keys($types[$type][1] ?? []) as $key) {
                $value = $row['data'][$key] ?? '';
                $data[$key] = is_string($value) ? trim(str_replace("\r\n", "\n", $value)) : '';
            }
            $out[] = ['type' => $type, 'place' => ($row['place'] ?? '') === 'top' ? 'top' : 'bottom', 'visible' => ($row['visible'] ?? '') === '1' ? 1 : 0, 'data' => $data];
        }
        if ($path === '/index.html') {
            // a home block is never lost: one that was not sent comes back hidden
            foreach (self::homeDefaults() as $block) {
                if (!in_array($block['type'], array_column($out, 'type'), true)) {
                    $out[] = ['visible' => 0] + $block;
                }
            }
        }
        return $out;
    }

    /** @return array<string,string> messages keyed "row.field", "row" or "form" */
    public static function errors(string $path, array $sections): array
    {
        $types = self::types($path);
        $errors = count($sections) > self::MAX + count(HomeBlocks::TYPES) ? ['form' => 'A page can have up to ' . self::MAX . ' sections.'] : [];
        $blocks = array_filter(array_column($sections, 'type'), static fn (string $t): bool => isset(HomeBlocks::TYPES[$t]));
        if (count($blocks) !== count(array_unique($blocks))) {
            $errors['form'] = 'A home page block can appear only once.';
        }
        foreach ($sections as $i => $s) {
            if (!isset($types[$s['type']])) {
                $errors['form'] = 'That kind of section cannot be used on this page.';
                continue;
            }
            foreach ($types[$s['type']][1] as $key => $field) {
                if ($problem = self::problem($field[1], $s['data'][$key], $field[2] ?? [])) {
                    $errors["$i.$key"] = $problem;
                }
            }
            if (isset(self::TYPES[$s['type']])) {
                if ($s['type'] === 'image' && $s['data']['image'] === '') {
                    $errors["$i.image"] = 'Choose a picture.';
                } elseif (implode('', $s['data']) === '') {
                    $errors[(string) $i] = 'Fill in this section or remove it.';
                }
            }
        }
        return $errors;
    }

    private static function problem(string $kind, string $value, array $columns): ?string
    {
        if (mb_strlen($value) > self::LIMITS[$kind]) {
            return 'Use ' . number_format(self::LIMITS[$kind]) . ' characters or fewer.';
        }
        if ($value === '') {
            return null;
        }
        if ($kind === 'image') {
            return preg_match('#^/(uploads|assets)/[^\s"\'<>\\\\?]+$#', $value) && !str_contains($value, '..') ? null : 'Use a picture from the Media library, for example /uploads/media/….';
        }
        if ($kind === 'link') {
            return Menus::validUrl($value) ? null : 'Use a page such as /products.html, a full https:// address, mailto:, tel: or #place-on-page.';
        }
        if ($kind === 'list') {
            foreach (self::lines($value, count($columns)) as $n => $cells) {
                foreach ($columns as $c => $column) {
                    if ($column !== 'line' && ($cells[$c] ?? '') !== '' && self::problem($column, $cells[$c], [])) {
                        return 'Line ' . ($n + 1) . ': check the ' . ($column === 'link' ? 'address' : 'picture') . '.';
                    }
                }
            }
        }
        return null;
    }

    /** A list field as rows of cells: one item per line, cells separated by "|". The last cell keeps any further "|". */
    public static function lines(string $value, int $columns): array
    {
        $rows = [];
        foreach (preg_split('/\R/u', $value) ?: [] as $line) {
            if (trim($line) !== '') {
                $rows[] = array_pad(array_map('trim', explode('|', $line, $columns)), $columns, '');
            }
        }
        return $rows;
    }

    /** The visible sections of one place as HTML; "" when there are none. */
    public static function html(\Oslo\View $view, array $sections, ?string $place = null): string
    {
        $out = '';
        foreach ($sections as $s) {
            if ($s['visible'] && isset(self::TYPES[$s['type']]) && ($place === null || $s['place'] === $place)) {
                $out .= trim($view->render("sections/{$s['type']}", ['d' => $s['data'] + self::blank($s['type'])['data']]));
            }
        }
        return $out;
    }
}
