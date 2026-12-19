<?php
declare(strict_types=1);

namespace Bingo;

use PDO;
use PDOException;
use RuntimeException;

final class Database
{
    private static ?PDO $pdo = null;

    public static function connection(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }

        $cfg = Bootstrap::config()['db'] ?? [];
        $host = (string) ($cfg['host'] ?? '127.0.0.1');
        $port = (int) ($cfg['port'] ?? 3306);
        $dbName = (string) ($cfg['database'] ?? '');
        $username = (string) ($cfg['username'] ?? '');
        $password = (string) ($cfg['password'] ?? '');
        $charset = (string) ($cfg['charset'] ?? 'utf8mb4');

        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $host, $port, $dbName, $charset);

        try {
            $pdo = new PDO($dsn, $username, $password, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES {$charset} COLLATE {$charset}_unicode_ci",
            ]);
        } catch (PDOException $e) {
            $debug = (bool) (Bootstrap::config()['app']['debug'] ?? false);
            $msg = $debug
                ? 'Erro ao conectar ao banco de dados: ' . $e->getMessage()
                : 'Não foi possível conectar ao banco de dados. Verifique config/config.php.';
            throw new RuntimeException($msg, 500, $e);
        }

        self::$pdo = $pdo;
        return self::$pdo;
    }

    public static function resetForTesting(): void
    {
        self::$pdo = null;
    }
}
