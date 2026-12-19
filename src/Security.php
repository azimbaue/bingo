<?php
declare(strict_types=1);

namespace Bingo;

final class Security
{
    public static function generatePublicCode(): string
    {
        return bin2hex(random_bytes(8)); // 16 hex chars (64 bits)
    }

    public static function generateOrganizerSecret(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '='); // 256 bits URL-safe
    }

    public static function hashOrganizerSecret(string $secret): string
    {
        return hash('sha256', $secret);
    }

    public static function verifyOrganizerSecret(string $secret, string $storedHash): bool
    {
        if ($secret === '' || strlen($storedHash) !== 64) {
            return false;
        }
        return hash_equals($storedHash, self::hashOrganizerSecret($secret));
    }

    public static function formatAccessKey(string $publicCode, string $secret): string
    {
        return $publicCode . '.' . $secret;
    }

    /**
     * Aceita a chave completa "<public_code>.<secret>" ou um link contendo "#recuperar=<public_code>.<secret>".
     *
     * @return array{public_code: string, secret: string}|null
     */
    public static function parseAccessKey(string $rawInput): ?array
    {
        $trimmed = trim($rawInput);
        if ($trimmed === '') {
            return null;
        }

        // Caso o organizador cole o link inteiro de recuperação
        if (str_contains($trimmed, '#recuperar=')) {
            $parts = explode('#recuperar=', $trimmed, 2);
            $trimmed = trim($parts[1]);
            $trimmed = urldecode($trimmed);
        }

        $segments = explode('.', $trimmed);
        if (count($segments) !== 2) {
            return null;
        }

        [$publicCode, $secret] = $segments;
        if (!preg_match('/^[a-f0-9]{12,32}$/', $publicCode)) {
            return null;
        }
        if (!preg_match('/^[A-Za-z0-9_-]{32,128}$/', $secret)) {
            return null;
        }

        return [
            'public_code' => $publicCode,
            'secret' => $secret,
        ];
    }

    public static function isValidPublicCode(string $publicCode): bool
    {
        return (bool) preg_match('/^[a-f0-9]{12,32}$/', $publicCode);
    }

    public static function grantRoomAccess(string $publicCode, int $roomId): string
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }

        if (!isset($_SESSION['organizer_rooms']) || !is_array($_SESSION['organizer_rooms'])) {
            $_SESSION['organizer_rooms'] = [];
        }

        $csrf = bin2hex(random_bytes(32));
        $_SESSION['organizer_rooms'][$publicCode] = [
            'room_id' => $roomId,
            'csrf_token' => $csrf,
            'granted_at' => time(),
        ];

        return $csrf;
    }

    /**
     * @return array{room_id: int, csrf_token: string, granted_at: int}|null
     */
    public static function getAuthorizedRoom(string $publicCode): ?array
    {
        if (!self::isValidPublicCode($publicCode)) {
            return null;
        }
        if (!isset($_SESSION['organizer_rooms'][$publicCode]) || !is_array($_SESSION['organizer_rooms'][$publicCode])) {
            return null;
        }

        $entry = $_SESSION['organizer_rooms'][$publicCode];
        if (!isset($entry['room_id'], $entry['csrf_token'])) {
            return null;
        }

        return [
            'room_id' => (int) $entry['room_id'],
            'csrf_token' => (string) $entry['csrf_token'],
            'granted_at' => (int) ($entry['granted_at'] ?? 0),
        ];
    }

    public static function verifyCsrf(string $publicCode, ?string $providedToken): bool
    {
        $auth = self::getAuthorizedRoom($publicCode);
        if ($auth === null || $providedToken === null || $providedToken === '') {
            return false;
        }
        return hash_equals($auth['csrf_token'], $providedToken);
    }

    public static function getBaseUrl(): string
    {
        $configured = trim((string) (Bootstrap::config()['app']['base_url'] ?? ''));
        if ($configured !== '') {
            return rtrim($configured, '/');
        }

        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ((int) ($_SERVER['SERVER_PORT'] ?? 80) === 443)
            || (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');

        $scheme = $isHttps ? 'https' : 'http';
        $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
        $scriptDir = dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/'));
        $scriptDir = str_replace('\\', '/', $scriptDir);
        if ($scriptDir === '/' || $scriptDir === '.') {
            $scriptDir = '';
        }

        return $scheme . '://' . $host . rtrim($scriptDir, '/');
    }

    public static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
