<?php
namespace Oslo;

use PDO;

final class Db
{
    public static function connect(Config $config): PDO
    {
        $db = new PDO($config->get('db.dsn'), $config->get('db.user'), $config->get('db.password'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $db->exec("SET NAMES utf8mb4");
        $db->exec("SET time_zone = '+00:00'");
        return $db;
    }

    /** Prepare, bind and execute in one call. */
    public static function run(PDO $db, string $sql, array $params = []): \PDOStatement
    {
        $statement = $db->prepare($sql);
        $statement->execute($params);
        return $statement;
    }
}
