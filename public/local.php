<?php
declare(strict_types=1);

/**
 * Página pública do modo local/offline ("Jogar sem internet").
 * Não inicia sessão PHP nem consulta banco MySQL — shell 100% público e cacheável
 * pelo Service Worker para rodar totalmente sem internet (IndexedDB + PDF local em JS).
 */
$candidates = [];
$envPrivateDir = getenv('BINGO_PRIVATE_DIR');
if (is_string($envPrivateDir) && trim($envPrivateDir) !== '') {
    $candidates[] = rtrim(trim($envPrivateDir), '/\\');
}
$candidates[] = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'bingo-app';
$candidates[] = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'bingo-app';
$candidates[] = dirname(__DIR__);
$appBaseDir = null;
foreach ($candidates as $dir) {
    if (is_file($dir . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Security.php')) {
        $appBaseDir = $dir;
        break;
    }
}
if ($appBaseDir === null) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Arquivos internos não encontrados.';
    exit;
}

require_once $appBaseDir . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Bootstrap.php';
require_once $appBaseDir . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Security.php';
require_once $appBaseDir . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'GambarePromoConfig.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . '_brand.php';

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: no-referrer');

$logoWebPath = findGambareLogoWebPath() ?? '';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bingando — Jogar sem internet</title>
    <?php renderBrandFavicon(); ?>
    <?php renderPwaHeadTags(); ?>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="page-local" data-logo-url="<?= \Bingo\Security::e($logoWebPath) ?>">
    <header class="topbar">
        <div class="container topbar-inner">
            <div class="brand">
                <?php renderHeaderBrandLogo(true); ?>
                <div class="brand-text">
                    <h1 class="brand-name">Bingando</h1>
                    <p class="brand-tagline">Diversão em família</p>
                </div>
            </div>
            <div class="topbar-actions">
                <span class="badge badge-local-mode">Neste aparelho (offline)</span>
                <a href="./#modo" class="btn btn-outline btn-sm">Novo bingo</a>
            </div>
        </div>
        <div class="room-subbar">
            <div class="container room-subbar-inner">
                <strong id="local-room-title" class="room-subbar-title">Bingando</strong>
                <div class="room-subbar-meta">
                    <span id="local-status-badge" class="badge badge-setup">Preparando</span>
                    <span id="local-mode-badge" class="badge badge-mode-pending">Aguardando...</span>
                </div>
            </div>
        </div>
    </header>

    <main class="container">
        <div id="local-alert" class="alert hidden" role="alert"></div>

        <!-- Fallback caso aberto diretamente sem prêmios/modalidade configurados -->
        <section id="local-unconfigured-card" class="card card-mode-pending hidden">
            <h2>Configure seu bingo primeiro</h2>
            <p class="muted">
                Escolha o título, a quantidade de prêmios e a regra (Quina ou Cartela cheia) de cada prêmio para começar neste aparelho.
            </p>
            <div class="btn-row">
                <a href="./#modo" class="btn btn-primary btn-lg">Configurar bingo sem internet</a>
            </div>
        </section>

        <!-- ETAPA 4: CARTELAS (OFFLINE) -->
        <section id="step-local-cards" class="stack-md hidden">
            <div class="card">
                <div class="step-illustration-wrap">
                    <img
                        src="img/Bingando_04_Cartelas.webp"
                        alt="Cartelas de bingo prontas para imprimir e jogar em família"
                        class="step-illustration-img"
                        loading="lazy"
                    >
                </div>
                <div class="card-header-row">
                    <div>
                        <h2 class="step-heading">Cartelas do seu bingo</h2>
                        <p id="local-cards-prizes-info" class="muted" style="margin: 4px 0 0;"></p>
                    </div>
                    <span id="local-cards-lock-badge" class="badge badge-setup">Passo 3 de 3</span>
                </div>

                <p class="muted">
                    Cada folha A4 vem com <strong>4 cartelas em grade 2 × 2</strong>, linhas de corte e código único — tudo gerado sem internet.
                    Todas as cartelas valem do 1º ao último prêmio: basta limpar as marcações a cada novo prêmio.
                </p>

                <div id="local-cards-summary" class="info-box hidden"></div>

                <form id="local-generate-cards-form" class="stack-md" style="margin-top: 14px;">
                    <div class="field-inline">
                        <label for="local-cards-quantity">Quantas cartelas você precisa?</label>
                        <input type="number" id="local-cards-quantity" min="1" max="200" value="10" required>
                    </div>
                    <div class="btn-row">
                        <button type="submit" id="btn-local-generate-cards" class="btn btn-primary btn-lg">
                            Gerar cartelas
                        </button>
                        <button type="button" id="btn-local-download-pdf" class="btn btn-secondary btn-lg hidden">
                            Baixar PDF
                        </button>
                        <button type="button" id="btn-local-go-to-draw" class="btn btn-primary btn-lg hidden">
                            Ir para o sorteio →
                        </button>
                    </div>
                </form>
            </div>
        </section>

        <!-- ETAPA 5: SORTEIO (OFFLINE) -->
        <section id="step-local-draw" class="stack-md hidden">
            <!-- Banner de destaque do prêmio atual -->
            <section id="local-prize-banner" class="card prize-banner">
                <div class="prize-banner-top">
                    <span id="local-prize-progress" class="prize-kicker">Prêmio 1 de 1</span>
                    <div class="btn-row">
                        <button type="button" id="btn-local-reprint-pdf-top" class="btn btn-outline btn-sm hidden">
                            Baixar / reimprimir PDF
                        </button>
                        <button type="button" id="btn-local-edit-cards" class="btn btn-outline btn-sm hidden">
                            Cartelas
                        </button>
                    </div>
                </div>
                <h2 id="local-prize-description" class="prize-title">Prêmio</h2>
                <p id="local-prize-rule-detail" class="prize-rule-pill"></p>
            </section>

            <!-- Resumo final (exibido somente quando o bingo for encerrado) -->
            <section id="local-final-summary" class="card card-final-summary hidden">
                <div class="step-illustration-wrap finish-illustration-wrap">
                    <img
                        src="img/Bingando_06_Encerramento.webp"
                        alt="Família comemorando o encerramento do Bingando com os prêmios"
                        class="step-illustration-img"
                        loading="lazy"
                    >
                </div>
                <h2>Bingo encerrado — Resumo dos prêmios</h2>
                <p class="muted">Confira abaixo todos os prêmios, quantas bolas saíram em cada rodada e os ganhadores conferidos.</p>
                <div id="local-final-summary-list" class="stack-sm"></div>
            </section>

            <!-- Bola da vez + Controles -->
            <section class="card draw-stage">
                <div class="card-header-row">
                    <h2>Bola da vez</h2>
                    <div class="draw-counter">
                        <span id="local-draw-count">0 de 75 bolas</span>
                        <span id="local-remaining-count" class="muted">(75 restantes)</span>
                    </div>
                </div>

                <div class="current-ball-wrap">
                    <div id="local-ball-circle" class="ball-hero ball-empty" aria-live="polite" aria-atomic="true">
                        <span id="local-ball-letter" class="ball-letter">—</span>
                        <span id="local-ball-number" class="ball-number">Pronto</span>
                    </div>
                    <p id="local-ball-caption" class="ball-caption muted">
                        Quando todos estiverem com as cartelas em mãos, toque para sortear a primeira bola.
                    </p>
                </div>

                <div class="draw-actions">
                    <button type="button" id="btn-local-draw" class="btn btn-primary btn-xl">
                        Sortear próxima bola
                    </button>
                    <div class="btn-row">
                        <button type="button" id="btn-local-next-prize" class="btn btn-secondary hidden">
                            Ir para o próximo prêmio →
                        </button>
                        <button type="button" id="btn-local-finish" class="btn btn-danger btn-sm">
                            Encerrar bingo
                        </button>
                    </div>
                </div>
            </section>

            <!-- Quadro geral B-I-N-G-O + Conferência por código lado a lado -->
            <div class="board-and-check-grid">
                <section class="card">
                    <div class="card-header-row">
                        <h2>Quadro geral B-I-N-G-O (1 a 75)</h2>
                        <span class="muted small-text">Última bola com ★ e borda dupla</span>
                    </div>
                    <div id="local-bingo-board" class="bingo-board"></div>

                    <!-- Histórico acessível sem ocupar o primeiro plano -->
                    <details class="details-box" style="margin-top: 14px;">
                        <summary>Ver histórico em ordem de sorteio (<span id="local-history-count">0</span> bolas)</summary>
                        <ol id="local-history-list" class="history-pills" style="margin-top: 10px;">
                            <li class="muted empty-hint">Nenhuma bola sorteada ainda neste prêmio.</li>
                        </ol>
                    </details>
                </section>

                <section class="card check-panel">
                    <h2>Conferir cartela</h2>
                    <p class="muted small-text">
                        Digite o código impresso na cartela. A conferência usa apenas a regra e as bolas deste prêmio salvas neste aparelho e <strong>não encerra a rodada automaticamente</strong>.
                    </p>

                    <form id="local-check-form" class="copy-row">
                        <input
                            type="text"
                            id="local-check-code"
                            placeholder="Código (ex.: 001-K7M4)"
                            autocomplete="off"
                            required
                        >
                        <button type="submit" id="btn-local-check" class="btn btn-primary">Conferir</button>
                    </form>

                    <div id="local-check-result" class="check-result hidden"></div>

                    <div class="verifications-box">
                        <h3>Ganhadores e empates deste prêmio</h3>
                        <div id="local-verifications-list" class="stack-sm">
                            <p class="muted empty-hint">Nenhuma cartela vencedora conferida neste prêmio.</p>
                        </div>
                    </div>

                    <details id="local-codes-details" class="details-box hidden">
                        <summary>Ver lista de códigos das cartelas (<span id="local-codes-count">0</span>)</summary>
                        <div id="local-codes-list" class="code-chips"></div>
                    </details>
                </section>
            </div>

            <!-- Faixa ilustrativa discreta abaixo dos controles principais do sorteio -->
            <div id="local-draw-illustration-strip" class="draw-illustration-strip">
                <img
                    src="img/Bingando_05_Sorteio.webp"
                    alt="Globo de sorteio do Bingando com a família reunida"
                    class="draw-illustration-img"
                    loading="lazy"
                >
            </div>

            <!-- Lista discreta de todos os prêmios (progresso e resultados anteriores preservados) -->
            <details id="local-all-prizes-details" class="card details-card hidden">
                <summary><strong>Ver todos os prêmios e ganhadores anteriores</strong></summary>
                <div id="local-all-prizes-list" class="stack-sm" style="margin-top: 12px;"></div>
            </details>
        </section>

        <!-- ETAPA 6 (MODO OFFLINE): OPÇÕES AVANÇADAS DE BACKUP (sem links de sala online!) -->
        <section class="card optional-links-card">
            <p class="optional-links-notice">
                <strong>Modo sem internet:</strong> os dados ficam salvos apenas neste aparelho. Outros aparelhos não acompanham ao vivo.
            </p>
            <details id="local-advanced-details" class="details-box" style="margin-top: 8px;">
                <summary><strong>Opções avançadas (backup)</strong> — exportar ou restaurar partida salva</summary>
                <div class="stack-sm" style="margin-top: 12px;">
                    <p class="muted small-text" style="margin: 0;">
                        Salve uma cópia completa (prêmios, cartelas e histórico de todas as rodadas) em arquivo JSON ou restaure um backup anterior. Se já houver partida em andamento, o app pede confirmação antes de substituir.
                    </p>
                    <div class="btn-row">
                        <button type="button" id="btn-local-export" class="btn btn-secondary btn-sm">
                            Exportar backup
                        </button>
                        <label for="input-local-import" class="btn btn-outline btn-sm">
                            Importar backup
                        </label>
                        <input type="file" id="input-local-import" accept=".json,application/json" class="hidden">
                    </div>
                </div>
            </details>
        </section>
    </main>

    <?php renderGambareFooter('Bingando — Modo sem internet neste aparelho • Salvo localmente sem depender de conexão.'); ?>

    <script src="assets/js/local-db.js"></script>
    <script src="assets/js/local-rules.js"></script>
    <script src="assets/js/pdf-local.js"></script>
    <script src="assets/js/local-app.js"></script>
    <script src="assets/js/pwa.js"></script>
</body>
</html>
