<?php
namespace Oslo\Data;

use Oslo\Db;
use PDO;

final class Slug
{
    public static function from(string $name): string
    {
        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name) ?: '';
        $slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($ascii)), '-');
        return rtrim(substr($slug, 0, 70), '-') ?: 'item';
    }

    /** $table is always a literal from this codebase. */
    public static function unique(PDO $db, string $table, string $name): string
    {
        $base = $slug = self::from($name);
        for ($n = 2; Db::run($db, "SELECT 1 FROM $table WHERE slug = ?", [$slug])->fetchColumn(); $n++) {
            $slug = "$base-$n";
        }
        return $slug;
    }
}
