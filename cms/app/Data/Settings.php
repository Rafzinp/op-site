<?php
namespace Oslo\Data;

use Oslo\Db;
use PDO;

final class Settings
{
    public function __construct(private PDO $db) {}

    /** @return array<string,string> */
    public function all(): array
    {
        return $this->db->query('SELECT name, value FROM settings')->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    public function get(string $key): string
    {
        return (string) (Db::run($this->db, 'SELECT value FROM settings WHERE name = ?', [$key])->fetchColumn() ?: '');
    }

    /** Only keys that already exist are updated. */
    public function save(array $values): void
    {
        $statement = $this->db->prepare('UPDATE settings SET value = ? WHERE name = ?');
        foreach ($values as $name => $value) {
            $statement->execute([$value, $name]);
        }
    }
}
