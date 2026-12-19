<?php
declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_brand.php';

use Bingo\Security;

$publicCode = (string) ($_GET['sala'] ?? '');
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bingando — Diversão em família | Acompanhar ao Vivo</title>
    <?php renderBrandFavicon(); ?>
    <?php renderPwaHeadTags(); ?>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="page-viewer" data-public-code="<?= Security::e($publicCode) ?>">
    <header class="topbar">
        <div class="container topbar-inner">
            <div class="brand">
                <?php renderHeaderBrandLogo(false); ?>
                <div class="brand-text">
                    <h1 class="brand-name">Bingando</h1>
                    <p class="brand-tagline">Diversão em família</p>
                </div>
            </div>
            <div class="topbar-actions">
                <span id="viewer-last-sync" class="sync-pill">Atualização automática</span>
            </div>
        </div>
        <div class="room-subbar">
            <div class="container room-subbar-inner">
                <strong id="viewer-room-title" class="room-subbar-title">Acompanhar ao vivo</strong>
                <div class="room-subbar-meta">
                    <span id="viewer-status-badge" class="badge badge-setup">Conectando...</span>
                    <span id="viewer-mode-badge" class="badge badge-mode-pending">Aguardando...</span>
                    <span class="badge badge-readonly">Somente leitura</span>
                </div>
            </div>
        </div>
    </header>

    <main class="container">
        <div id="viewer-alert" class="alert hidden" role="alert"></div>

        <!-- Destaque do prêmio atual -->
        <section id="viewer-prize-banner" class="card prize-banner hidden">
            <div class="prize-banner-top">
                <span id="viewer-prize-progress" class="prize-kicker">Prêmio 1 de 1</span>
            </div>
            <h2 id="viewer-prize-description" class="prize-title">Prêmio</h2>
            <p id="viewer-prize-rule-detail" class="prize-rule-pill"></p>
        </section>

        <!-- Resumo final (quando o bingo for encerrado) -->
        <section id="viewer-final-summary" class="card card-final-summary hidden">
            <div class="step-illustration-wrap finish-illustration-wrap">
                <img
                    src="img/Bingando_06_Encerramento.webp"
                    alt="Família comemorando o encerramento do Bingando com os prêmios"
                    class="step-illustration-img"
                    loading="lazy"
                >
            </div>
            <h2>Bingo encerrado — Resumo dos prêmios</h2>
            <div id="viewer-final-summary-list" class="stack-sm"></div>
        </section>

        <section class="card draw-stage viewer-hero">
            <div class="card-header-row">
                <h2>Bola da vez</h2>
                <div class="draw-counter">
                    <span id="viewer-draw-count">0 de 75 bolas</span>
                </div>
            </div>

            <div class="current-ball-wrap">
                <div id="viewer-ball-circle" class="ball-hero ball-hero-tv ball-empty" aria-live="polite" aria-atomic="true">
                    <span id="viewer-ball-letter" class="ball-letter">—</span>
                    <span id="viewer-ball-number" class="ball-number">Aguardando</span>
                </div>
                <p id="viewer-ball-caption" class="ball-caption muted">
                    Acompanhe as bolas sorteadas em tempo real. A tela atualiza automaticamente a cada poucos segundos.
                </p>
            </div>

            <div id="viewer-verifications-wrap" class="verifications-box hidden">
                <h3>Ganhadores conferidos neste prêmio</h3>
                <div id="viewer-verifications-list" class="stack-sm"></div>
            </div>
        </section>

        <section class="card">
            <div class="card-header-row">
                <h2>Quadro geral B-I-N-G-O (1 a 75)</h2>
                <span class="muted small-text">Centro da cartela é livre • Última bola com ★ e borda dupla</span>
            </div>
            <div id="viewer-bingo-board" class="bingo-board"></div>

            <details class="details-box" style="margin-top: 14px;">
                <summary>Ver histórico em ordem de sorteio (<span id="viewer-history-count">0</span> bolas)</summary>
                <ol id="viewer-history-list" class="history-pills" style="margin-top: 10px;">
                    <li class="muted empty-hint">Nenhuma bola sorteada ainda neste prêmio.</li>
                </ol>
            </details>
        </section>

        <div id="viewer-draw-illustration-strip" class="draw-illustration-strip">
            <img
                src="img/Bingando_05_Sorteio.webp"
                alt="Globo de sorteio do Bingando com a família reunida"
                class="draw-illustration-img"
                loading="lazy"
            >
        </div>

        <details id="viewer-all-prizes-details" class="card details-card hidden">
            <summary><strong>Ver todos os prêmios e ganhadores anteriores</strong></summary>
            <div id="viewer-all-prizes-list" class="stack-sm" style="margin-top: 12px;"></div>
        </details>
    </main>

    <?php renderGambareFooter('Painel somente leitura para jogadores • Atualização periódica automática.'); ?>

    <script src="assets/js/viewer.js"></script>
</body>
</html>
