<?php
namespace Oslo\Data;

use PDO;

final class Migrator
{
    /** @return string[] names of the files applied by this call */
    public static function run(PDO $db, string $dir): array
    {
        $db->exec('CREATE TABLE IF NOT EXISTS migrations (name VARCHAR(190) PRIMARY KEY) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $done = $db->query('SELECT name FROM migrations')->fetchAll(PDO::FETCH_COLUMN);
        $files = glob($dir . '/*.sql') ?: [];
        sort($files);
        $applied = [];
        foreach ($files as $file) {
            $name = basename($file);
            if (in_array($name, $done, true)) {
                continue;
            }
            // statements are separated by a semicolon at the end of a line
            foreach (preg_split('/;\s*$/m', file_get_contents($file)) as $sql) {
                if (trim($sql) !== '') {
                    $db->exec($sql);
                }
            }
            $db->prepare('INSERT INTO migrations (name) VALUES (?)')->execute([$name]);
            $applied[] = $name;
        }
        return $applied;
    }
}
