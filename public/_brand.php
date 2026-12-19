<?php
declare(strict_types=1);

const GAMBARE_PORTFOLIO_URL = 'https://gambare.webexpresso.com.br';
const GAMBARE_INSTAGRAM_URL = 'https://www.instagram.com/gambare_solucoes_tecnologica/';
const GAMBARE_WHATSAPP_URL = 'https://wa.me/5598985190410';

/**
 * Localiza a logo oficial da Gambare em public/img/ (ou public/assets/img/)
 * sem inventar, redesenhar, esticar ou recolorir.
 */
function findGambareLogoWebPath(): ?string
{
    $candidates = [
        'img/logo_gambare.png',
        'img/logo_gambare.svg',
        'img/logo_gambare.webp',
        'img/logo_gambare.jpg',
        'img/logo_gambare.jpeg',
        'assets/img/gambare-logo.png',
        'assets/img/gambare-logo.svg',
    ];

    foreach ($candidates as $relPath) {
        $fullPath = __DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relPath);
        if (is_file($fullPath)) {
            return $relPath;
        }
    }

    return null;
}

function renderBrandFavicon(): void
{
    $candidates = [
        ['path' => 'img/Bingando_Icone_192.png', 'sizes' => '192x192'],
        ['path' => 'img/Bingando_Icone_512.png', 'sizes' => '512x512'],
    ];
    foreach ($candidates as $item) {
        $abs = __DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $item['path']);
        if (is_file($abs)) {
            echo '<link rel="icon" type="image/png" sizes="' . $item['sizes'] . '" href="' . \Bingo\Security::e($item['path']) . '">' . "\n";
            return;
        }
    }

    $logoPath = findGambareLogoWebPath();
    if ($logoPath === null) {
        return;
    }
    echo '<link rel="icon" type="image/png" href="' . \Bingo\Security::e($logoPath) . '">' . "\n";
}

function renderPwaHeadTags(): void
{
    echo '<link rel="manifest" href="manifest.webmanifest">' . "\n";
    echo '    <meta name="theme-color" content="#14101E">' . "\n";
    echo '    <meta name="mobile-web-app-capable" content="yes">' . "\n";
    echo '    <meta name="apple-mobile-web-app-capable" content="yes">' . "\n";
    echo '    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">' . "\n";
    echo '    <meta name="apple-mobile-web-app-title" content="Bingando">' . "\n";
    echo '    <link rel="apple-touch-icon" sizes="180x180" href="img/Bingando_Icone_180.png">' . "\n";
}

function renderHeaderBrandLogo(bool $linkToHome = false): void
{
    $logoPath = findGambareLogoWebPath();
    if ($logoPath !== null) {
        $img = '<img src="' . \Bingo\Security::e($logoPath) . '" alt="Logo Gambare" class="topbar-logo">';
        if ($linkToHome) {
            echo '<a href="./" class="topbar-logo-link" title="Voltar ao início do Bingando">' . $img . '</a>';
        } else {
            echo '<span class="topbar-logo-link">' . $img . '</span>';
        }
        return;
    }

    if ($linkToHome) {
        echo '<a href="./" class="brand-badge" title="Voltar ao início do Bingando">75</a>';
    } else {
        echo '<span class="brand-badge" aria-hidden="true">75</span>';
    }
}

/**
 * Card completo da Gambare para a tela de abertura (funciona totalmente offline,
 * exibindo aviso discreto quando não há internet para links externos).
 */
function renderGambareServicesCard(string $extraClasses = '', string $elementId = ''): void
{
    $card = \Bingo\GambarePromoConfig::getFixedCard();
    if (!$card['enabled']) {
        return;
    }

    $logoRel = $card['logo_path'];
    $logoAbs = __DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $logoRel);
    $hasLogo = ($logoRel !== '' && is_file($logoAbs));

    $classes = trim('card gambare-services-card ' . $extraClasses);
    $idAttr = $elementId !== '' ? ' id="' . \Bingo\Security::e($elementId) . '"' : '';

    echo '<section' . $idAttr . ' class="' . \Bingo\Security::e($classes) . '" aria-label="Serviços da Gambare">';
    if ($hasLogo) {
        echo '<div class="gambare-services-logo-wrap">';
        echo '<img src="' . \Bingo\Security::e($logoRel) . '" alt="' . \Bingo\Security::e($card['logo_alt']) . '" class="gambare-services-logo" loading="eager">';
        echo '</div>';
    }
    echo '<div class="gambare-services-body">';
    echo '<h2>' . \Bingo\Security::e($card['title']) . '</h2>';
    echo '<p class="muted">' . \Bingo\Security::e($card['text']) . '</p>';
    echo '<div class="gambare-services-links">';
    if ($card['cta_url'] !== '') {
        echo '<a href="' . \Bingo\Security::e($card['cta_url']) . '" target="_blank" rel="noopener noreferrer" class="btn btn-primary btn-sm">'
            . \Bingo\Security::e($card['cta_label']) . '</a>';
    }
    if ($card['whatsapp_url'] !== '') {
        echo '<a href="' . \Bingo\Security::e($card['whatsapp_url']) . '" target="_blank" rel="noopener noreferrer" class="btn btn-whatsapp btn-sm">'
            . \Bingo\Security::e($card['whatsapp_label']) . '</a>';
    }
    if ($card['instagram_url'] !== '') {
        echo '<a href="' . \Bingo\Security::e($card['instagram_url']) . '" target="_blank" rel="noopener noreferrer" class="btn btn-outline btn-sm">'
            . \Bingo\Security::e($card['instagram_label']) . '</a>';
    }
    echo '</div>';
    echo '<p class="offline-links-hint small-text muted hidden">Sem internet: a arte e o modo offline funcionam normalmente, mas os links externos precisam de conexão.</p>';
    echo '</div>';
    echo '</section>';
}

/**
 * Rodapé discreto da Gambare exibido em todas as telas públicas, com portfólio e contatos
 * abrindo em nova aba para nunca interromper a partida.
 */
function renderGambareFooter(string $noteText = ''): void
{
    $logoPath = findGambareLogoWebPath();
    $portfolioUrl = \Bingo\Security::e(GAMBARE_PORTFOLIO_URL);
    $instagramUrl = \Bingo\Security::e(GAMBARE_INSTAGRAM_URL);
    $whatsappUrl = \Bingo\Security::e(GAMBARE_WHATSAPP_URL);

    echo '<footer class="footer">';
    echo '<div class="container footer-inner">';
    if ($noteText !== '') {
        echo '<p class="footer-note">' . \Bingo\Security::e($noteText) . '</p>';
    }
    echo '<div class="footer-brand-row">';
    echo '<a href="' . $portfolioUrl . '" target="_blank" rel="noopener noreferrer" class="footer-brand footer-brand-link" title="Portfólio Gambare">';
    if ($logoPath !== null) {
        echo '<img src="' . \Bingo\Security::e($logoPath) . '" alt="Logo Gambare" class="gambare-logo">';
    }
    echo '<span class="footer-credit">Desenvolvido por <strong>Gambare</strong></span>';
    echo '</a>';
    echo '<nav class="footer-links" aria-label="Contatos da Gambare">';
    echo '<a href="' . $portfolioUrl . '" target="_blank" rel="noopener noreferrer">Portfólio</a>';
    echo '<span aria-hidden="true">•</span>';
    echo '<a href="' . $instagramUrl . '" target="_blank" rel="noopener noreferrer">Instagram</a>';
    echo '<span aria-hidden="true">•</span>';
    echo '<a href="' . $whatsappUrl . '" target="_blank" rel="noopener noreferrer">WhatsApp</a>';
    echo '</nav>';
    echo '</div>';
    echo '<p class="footer-offline-note offline-links-hint hidden">Sem internet: os links externos precisam de conexão.</p>';
    echo '</div>';
    echo '</footer>';
}
