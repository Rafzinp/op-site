<?php
namespace Oslo\Site;

use Oslo\Data\Menus;

/**
 * Turns the plain text an admin writes into safe HTML. Nothing typed is ever passed through as HTML.
 *   ## Heading   ### Smaller heading   - bullet   1. numbered   **bold**   *italic*
 *   [link text](/page or https://…)   ![picture description](/uploads/…)   blank line = new paragraph
 */
final class Content
{
    public static function html(string $text): string
    {
        $out = [];
        foreach (preg_split('/\R\s*\R/u', trim(str_replace("\r\n", "\n", $text))) ?: [] as $block) {
            $lines = array_values(array_filter(array_map('rtrim', preg_split('/\R/u', $block) ?: []), static fn ($l) => trim($l) !== ''));
            if (!$lines) {
                continue;
            }
            if (preg_match('/^(#{2,3})\s+(.+)$/', $lines[0], $m)) {
                $level = strlen($m[1]);
                $out[] = "<h$level>" . self::inline($m[2]) . "</h$level>";
                $lines = array_slice($lines, 1);
                if (!$lines) {
                    continue;
                }
            }
            if (!array_diff(array_map(static fn ($l) => (bool) preg_match('/^[-*]\s+/', $l), $lines), [true])) {
                $out[] = '<ul>' . implode('', array_map(static fn ($l) => '<li>' . self::inline(preg_replace('/^[-*]\s+/', '', $l)) . '</li>', $lines)) . '</ul>';
            } elseif (!array_diff(array_map(static fn ($l) => (bool) preg_match('/^\d+[.)]\s+/', $l), $lines), [true])) {
                $out[] = '<ol>' . implode('', array_map(static fn ($l) => '<li>' . self::inline(preg_replace('/^\d+[.)]\s+/', '', $l)) . '</li>', $lines)) . '</ol>';
            } elseif (count($lines) === 1 && preg_match('/^!\[[^\]]*\]\([^)\s]+\)$/', trim($lines[0]))) {
                $out[] = '<p class="figure">' . self::inline(trim($lines[0])) . '</p>';
            } else {
                $out[] = '<p>' . implode('<br>', array_map(static fn ($l) => self::inline(trim($l)), $lines)) . '</p>';
            }
        }
        return implode("\n", $out);
    }

    private static function inline(string $text): string
    {
        $s = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        // pictures from the media library only
        $s = preg_replace_callback('/!\[([^\]]{0,200})\]\(([^)\s]{1,300})\)/u', static function (array $m): string {
            $url = html_entity_decode($m[2], ENT_QUOTES, 'UTF-8');
            return preg_match('#^/(uploads|assets)/[A-Za-z0-9_./-]+$#', $url) && !str_contains($url, '..')
                ? '<img src="' . e($url) . '" alt="' . $m[1] . '" loading="lazy">' : $m[1];
        }, $s) ?? $s;
        $s = preg_replace_callback('/\[([^\]]{1,200})\]\(([^)\s]{1,300})\)/u', static function (array $m): string {
            $url = html_entity_decode($m[2], ENT_QUOTES, 'UTF-8');
            return Menus::validUrl($url) ? '<a href="' . e($url) . '"' . (str_starts_with($url, 'https://') ? ' rel="noopener"' : '') . '>' . $m[1] . '</a>' : $m[1];
        }, $s) ?? $s;
        $s = preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', $s) ?? $s;
        return preg_replace('/(?<![*\w])\*([^*\s][^*]*?)\*(?![*\w])/u', '<em>$1</em>', $s) ?? $s;
    }

    /** The first words of the text without the markup, for a search description. */
    public static function excerpt(string $text, int $max = 160): string
    {
        $plain = preg_replace(['/!\[[^\]]*\]\([^)]*\)/u', '/\[([^\]]*)\]\([^)]*\)/u', '/^#{2,3}\s+/mu', '/^[-*]\s+/mu', '/^\d+[.)]\s+/mu', '/[*]+/'], ['', '$1', '', '', '', ''], $text) ?? $text;
        $plain = trim(preg_replace('/\s+/u', ' ', $plain) ?? '');
        return mb_strlen($plain) > $max ? rtrim(mb_substr($plain, 0, $max - 1)) . '…' : $plain;
    }
}
