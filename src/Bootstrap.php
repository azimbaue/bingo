<?php
declare(strict_types=1);

namespace Bingo;

final class Bootstrap
{
    private static bool $initialized = false;
    /** @var array<string, mixed> */
    private static array $config = [];
    private static string $baseDir = '';

    public static function init(?string $customBaseDir = null): void
    {
        if (self::$initialized) {
            return;
        }

        self::$baseDir = $customBaseDir ?? dirname(__DIR__);

        spl_autoload_register(static function (string $class): void {
            $prefix = 'Bingo\\';
            if (!str_starts_with($class, $prefix)) {
                return;
            }
            $relative = substr($class, strlen($prefix));
            $file = self::$baseDir . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . str_replace('\\', DIRECTORY_SEPARATOR, $relative) . '.php';
            if (is_file($file)) {
                require_once $file;
            }
        });

        $configFile = self::$baseDir . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'config.php';
        if (!is_file($configFile)) {
            http_response_code(500);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Arquivo de configuração não encontrado. Copie config/config.example.php para config/config.php e informe os dados do banco MySQL/MariaDB.';
            exit;
        }

        /** @var array<string, mixed> $loaded */
        $loaded = require $configFile;
        self::$config = $loaded;

        $timezone = (string) (self::$config['app']['timezone'] ?? 'America/Sao_Paulo');
        date_default_timezone_set($timezone);

        $debug = (bool) (self::$config['app']['debug'] ?? false);
        ini_set('display_errors', $debug ? '1' : '0');
        error_reporting(E_ALL);

        if (PHP_SAPI !== 'cli') {
            self::sendSecurityHeaders();
            self::startSecureSession();
        }

        self::$initialized = true;
    }

    /**
     * @return array<string, mixed>
     */
    public static function config(): array
    {
        return self::$config;
    }

    public static function baseDir(): string
    {
        return self::$baseDir;
    }

    public static function loadFpdf(): void
    {
        if (class_exists(\FPDF::class, false)) {
            return;
        }

        $candidates = [
            self::$baseDir . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'setasign' . DIRECTORY_SEPARATOR . 'fpdf' . DIRECTORY_SEPARATOR . 'fpdf.php',
            self::$baseDir . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'fpdf' . DIRECTORY_SEPARATOR . 'fpdf.php',
        ];

        foreach ($candidates as $path) {
            if (is_file($path)) {
                require_once $path;
                return;
            }
        }

        throw new \RuntimeException('Biblioteca FPDF não encontrada em vendor/setasign/fpdf/ ou lib/fpdf/. Consulte o README.');
    }

    private static function sendSecurityHeaders(): void
    {
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: no-referrer');
    }

    private static function startSecureSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $sessionName = (string) (self::$config['app']['session_name'] ?? 'BINGORECSESSID');
        session_name($sessionName);

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');

        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ((int) ($_SERVER['SERVER_PORT'] ?? 80) === 443)
            || (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');

        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        session_start();
    }
}
