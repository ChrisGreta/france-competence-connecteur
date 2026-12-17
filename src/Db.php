<?php
declare(strict_types=1);

final class Db
{
    private static ?PDO $pdo = null;

    public static function connect(array $db, bool $withDatabase = true): PDO
    {
        $dsn = 'mysql:host=' . $db['host'] . ';port=' . (int) ($db['port'] ?? 3306) . ';charset=' . ($db['charset'] ?? 'utf8mb4');
        if ($withDatabase) {
            $dsn .= ';dbname=' . $db['name'];
        }
        return new PDO($dsn, (string) $db['user'], (string) $db['pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }

    public static function pdo(array $db): PDO
    {
        return self::$pdo ??= self::connect($db, true);
    }
}
