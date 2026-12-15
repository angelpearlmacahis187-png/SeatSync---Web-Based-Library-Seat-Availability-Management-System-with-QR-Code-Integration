<?php
namespace App\Models;
use PDO;
class Database
{
    private static ?PDO $connection = null;
    public static function connection(): PDO
    {
        if (!self::$connection) {
            $dsn =
                "mysql:host=" .
                cfg("DB_HOST", "127.0.0.1") .
                ";port=" .
                cfg("DB_PORT", "3306") .
                ";dbname=" .
                cfg("DB_NAME", "seatsync") .
                ";charset=utf8mb4";
            self::$connection = new PDO($dsn, cfg("DB_USER", "seatsync_app"), cfg("DB_PASSWORD"), [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            self::$connection->exec("SET time_zone='+00:00'");
        }
        return self::$connection;
    }
    public static function locked(callable $job): mixed
    {
        $db = self::connection();
        $db->beginTransaction();
        try {
            run("SELECT id FROM system_lock WHERE id=1 FOR UPDATE")->fetch();
            $r = $job();
            $db->commit();
            return $r;
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }
}
