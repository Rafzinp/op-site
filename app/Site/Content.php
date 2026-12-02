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

    /**
     * One pass over the raw text: pictures and links are found first, everything between them is escaped and then
     * given bold and italic. Generated tags are never scanned again, and a link or picture address comes only from
     * the original text after it has been checked.
     */
    private static function inline(string $text): string
    {
        preg_match_all('/!\[([^\]\[]{0,200})\]\(([^)\s]{1,300})\)|\[([^\]\[]{1,200})\]\(([^)\s]{1,300})\)/u', $text, $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        $out = '';
        $pos = 0;
        foreach ($found as $m) {
            [$whole, $start] = $m[0];
            $out .= self::emphasis(substr($text, $pos, $start - $pos));
            $pos = $start + strlen($whole);
            if (($m[2][1] ?? -1) >= 0 && ($m[2][0] ?? '') !== '') {
                [$alt, $url] = [$m[1][0], $m[2][0]];
                $out .= preg_match('#^/(uploads|assets)/[A-Za-z0-9_./-]+$#', $url) && !str_contains($url, '..')
                    ? '<img src="' . e($url) . '" alt="' . e($alt) . '" loading="lazy">' : e($alt);
            } else {
                [$label, $url] = [$m[3][0], $m[4][0]];
                $out .= Menus::validUrl($url)
                    ? '<a href="' . e($url) . '"' . (str_starts_with($url, 'https://') ? ' rel="noopener"' : '') . '>' . self::emphasis($label) . '</a>' : self::emphasis($label);
            }
        }
        return $out . self::emphasis(substr($text, $pos));
    }

    /** Escapes plain text and turns **bold** and *italic* into tags. The only tags it adds are strong and em. */
    private static function emphasis(string $plain): string
    {
        $s = htmlspecialchars($plain, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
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
