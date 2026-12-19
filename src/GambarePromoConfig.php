<?php
declare(strict_types=1);

namespace Bingo;

final class GambarePromoConfig
{
    /**
     * Carrega a configuração do card fixo "Serviços da Gambare" a partir de config/gambare.php.
     * Funciona de forma totalmente independente do Instagram.
     *
     * @return array{
     *   enabled: bool,
     *   title: string,
     *   text: string,
     *   logo_path: string,
     *   logo_alt: string,
     *   cta_label: string,
     *   cta_url: string
     * }
     */
    public static function getFixedCard(?string $baseDir = null): array
    {
        $root = $baseDir ?? Bootstrap::baseDir();
        $file = $root . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'gambare.php';

        $raw = [];
        if (is_file($file)) {
            $loaded = require $file;
            if (is_array($loaded)) {
                $raw = $loaded;
            }
        }

        $ctaUrl = self::sanitizeHttpUrl((string) ($raw['cta_url'] ?? ''));
        $whatsappUrl = self::sanitizeHttpUrl((string) ($raw['whatsapp_url'] ?? 'https://wa.me/5598985190410'));
        $instagramUrl = self::sanitizeHttpUrl((string) ($raw['instagram_url'] ?? 'https://www.instagram.com/gambare_solucoes_tecnologica/'));

        return [
            'enabled' => array_key_exists('enabled', $raw) ? (bool) $raw['enabled'] : true,
            'title' => trim((string) ($raw['title'] ?? 'Serviços da Gambare')) ?: 'Serviços da Gambare',
            'text' => trim((string) ($raw['text'] ?? 'Sites, artes para redes sociais e materiais personalizados para o seu negócio')),
            'logo_path' => ltrim(trim((string) ($raw['logo_path'] ?? 'img/logo_gambare.png')), '/'),
            'logo_alt' => trim((string) ($raw['logo_alt'] ?? 'Logo Gambare')) ?: 'Logo Gambare',
            'cta_label' => trim((string) ($raw['cta_label'] ?? 'Ver portfólio')) ?: 'Ver portfólio',
            'cta_url' => $ctaUrl,
            'whatsapp_label' => trim((string) ($raw['whatsapp_label'] ?? 'Falar no WhatsApp')) ?: 'Falar no WhatsApp',
            'whatsapp_url' => $whatsappUrl,
            'instagram_label' => trim((string) ($raw['instagram_label'] ?? 'Instagram')) ?: 'Instagram',
            'instagram_url' => $instagramUrl,
        ];
    }

    public static function sanitizeHttpUrl(string $url): string
    {
        $trimmed = trim($url);
        if ($trimmed === '') {
            return '';
        }
        $parts = parse_url($trimmed);
        if (!is_array($parts)) {
            return '';
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if ($scheme !== 'https' && $scheme !== 'http') {
            return '';
        }
        if (empty($parts['host'])) {
            return '';
        }
        return $trimmed;
    }
}
