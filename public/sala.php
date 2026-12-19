<?php
declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_brand.php';

use Bingo\Security;

$publicCode = (string) ($_GET['sala'] ?? '');
$auth = Security::getAuthorizedRoom($publicCode);
$isAuthorized = $auth !== null;
$csrfToken = $auth['csrf_token'] ?? '';
$baseUrl = Security::getBaseUrl();
$publicUrl = $isAuthorized ? ($baseUrl . '/acompanhar.php?sala=' . rawurlencode($publicCode)) : '';
$pdfUrl = $isAuthorized ? ($baseUrl . '/pdf.php?sala=' . rawurlencode($publicCode)) : '';
$logoWebPath = findGambareLogoWebPath() ?? '';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bingando — Diversão em família | Organizador</title>
    <?php renderBrandFavicon(); ?>
    <?php renderPwaHeadTags(); ?>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body
    data-public-code="<?= Security::e($publicCode) ?>"
    data-csrf-token="<?= Security::e($csrfToken) ?>"
    data-authorized="<?= $isAuthorized ? '1' : '0' ?>"
    data-public-url="<?= Security::e($publicUrl) ?>"
    data-pdf-url="<?= Security::e($pdfUrl) ?>"
    data-logo-url="<?= Security::e($logoWebPath) ?>"
>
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
                <a href="./#modo" class="btn btn-outline btn-sm">Novo bingo</a>
            </div>
        </div>
        <?php if ($isAuthorized): ?>
            <div class="room-subbar">
                <div class="container room-subbar-inner">
                    <strong id="header-room-title" class="room-subbar-title">Carregando bingo...</strong>
                    <div class="room-subbar-meta">
                        <span id="header-status-badge" class="badge badge-setup">Carregando...</span>
                        <span id="header-mode-badge" class="badge badge-mode-pending">Aguardando...</span>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </header>

    <main class="container">
        <?php if (!$isAuthorized): ?>
            <section class="card max-narrow">
                <h2>Acesso restrito ao organizador</h2>
                <p class="muted">
                    Para gerenciar esta sala online, cole a chave privada ou o link privado de recuperação salvo ao criar a sala.
                </p>
                <div id="gate-alert" class="alert hidden" role="alert"></div>
                <form id="gate-recover-form" class="stack-md">
                    <div class="field">
                        <label for="gate-access-key">Chave privada ou link de recuperação</label>
                        <textarea id="gate-access-key" rows="3" required placeholder="Cole sua chave privada aqui"></textarea>
                    </div>
                    <div class="btn-row">
                        <button type="submit" class="btn btn-primary">Recuperar acesso</button>
                        <a href="./" class="btn btn-outline">Voltar à abertura</a>
                    </div>
                </form>
            </section>
            <script src="assets/js/home.js"></script>
        <?php else: ?>
            <div id="org-alert" class="alert hidden" role="alert"></div>

            <!-- Fallback para salas legadas sem modalidade definida -->
            <section id="legacy-mode-card" class="card card-mode-pending hidden">
                <h2>Defina a regra da rodada</h2>
                <p class="muted small-text">Escolha Quina ou Cartela cheia para liberar o sorteio desta sala.</p>
                <form id="legacy-rules-form" class="stack-sm">
                    <div class="mode-options">
                        <label class="mode-option">
                            <input type="radio" name="legacy_game_mode" id="legacy-mode-quina" value="quina">
                            <div class="mode-option-body"><strong>Quina</strong></div>
                        </label>
                        <label class="mode-option">
                            <input type="radio" name="legacy_game_mode" id="legacy-mode-full" value="full_card">
                            <div class="mode-option-body"><strong>Cartela cheia</strong></div>
                        </label>
                    </div>
                    <button type="submit" class="btn btn-primary">Confirmar regra</button>
                </form>
            </section>

            <!-- ETAPA 4: CARTELAS -->
            <section id="step-cards" class="stack-md hidden">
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
                            <p id="cards-step-prizes-info" class="muted" style="margin: 4px 0 0;"></p>
                        </div>
                        <span id="cards-lock-badge" class="badge badge-setup">Passo 3 de 3</span>
                    </div>

                    <p class="muted">
                        Cada folha A4 vem com <strong>4 cartelas em grade 2 × 2</strong>, linhas de corte e código único.
                        Todas as cartelas são usadas do 1º ao último prêmio — basta limpar as marcações a cada novo prêmio.
                    </p>

                    <div id="cards-status-summary" class="info-box hidden"></div>

                    <form id="generate-cards-form" class="stack-md" style="margin-top: 14px;">
                        <div class="field-inline">
                            <label for="cards-quantity">Quantas cartelas você precisa?</label>
                            <input type="number" id="cards-quantity" min="1" max="200" value="10" required>
                        </div>
                        <div class="btn-row">
                            <button type="submit" id="btn-generate-cards" class="btn btn-primary btn-lg">
                                Gerar cartelas
                            </button>
                            <a id="btn-download-pdf" href="<?= Security::e($pdfUrl) ?>" class="btn btn-secondary btn-lg hidden">
                                Baixar PDF
                            </a>
                            <button type="button" id="btn-go-to-draw" class="btn btn-primary btn-lg hidden">
                                Ir para o sorteio →
                            </button>
                        </div>
                    </form>
                </div>
            </section>

            <!-- ETAPA 5: SORTEIO -->
            <section id="step-draw" class="stack-md hidden">
                <!-- Banner de destaque do prêmio atual -->
                <section id="prize-banner" class="card prize-banner">
                    <div class="prize-banner-top">
                        <span id="prize-progress-label" class="prize-kicker">Prêmio 1 de 1</span>
                        <div class="btn-row">
                            <a id="btn-reprint-pdf-top" href="<?= Security::e($pdfUrl) ?>" class="btn btn-outline btn-sm hidden">
                                Baixar / reimprimir PDF
                            </a>
                            <button type="button" id="btn-edit-cards-before-start" class="btn btn-outline btn-sm hidden">
                                Cartelas
                            </button>
                        </div>
                    </div>
                    <h2 id="prize-description-heading" class="prize-title">Prêmio</h2>
                    <p id="prize-rule-detail" class="prize-rule-pill"></p>
                </section>

                <!-- Resumo final (exibido somente quando o bingo for encerrado) -->
                <section id="final-summary-card" class="card card-final-summary hidden">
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
                    <div id="final-summary-list" class="stack-sm"></div>
                </section>

                <!-- Bola da vez + Botão principal -->
                <section class="card draw-stage">
                    <div class="card-header-row">
                        <h2>Bola da vez</h2>
                        <div class="draw-counter">
                            <span id="draw-count-text">0 de 75 bolas</span>
                            <span id="remaining-count-text" class="muted">(75 restantes)</span>
                        </div>
                    </div>

                    <div class="current-ball-wrap">
                        <div id="current-ball-circle" class="ball-hero ball-empty" aria-live="polite" aria-atomic="true">
                            <span id="current-ball-letter" class="ball-letter">—</span>
                            <span id="current-ball-number" class="ball-number">Pronto</span>
                        </div>
                        <p id="current-ball-caption" class="ball-caption muted">
                            Quando todos estiverem com as cartelas em mãos, toque para sortear a primeira bola.
                        </p>
                    </div>

                    <div class="draw-actions">
                        <button type="button" id="btn-draw-ball" class="btn btn-primary btn-xl">
                            Sortear próxima bola
                        </button>
                        <div class="btn-row">
                            <button type="button" id="btn-next-prize" class="btn btn-secondary hidden">
                                Ir para o próximo prêmio →
                            </button>
                            <button type="button" id="btn-finish-room" class="btn btn-danger btn-sm">
                                Encerrar bingo
                            </button>
                            <button type="button" id="btn-sync-state" class="btn btn-outline btn-sm">
                                Sincronizar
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
                        <div id="bingo-board" class="bingo-board"></div>

                        <!-- Histórico acessível sem ocupar o primeiro plano -->
                        <details class="details-box" style="margin-top: 14px;">
                            <summary>Ver histórico em ordem de sorteio (<span id="history-count-badge">0</span> bolas)</summary>
                            <ol id="drawn-history-list" class="history-pills" style="margin-top: 10px;">
                                <li class="muted empty-hint">Nenhuma bola sorteada ainda neste prêmio.</li>
                            </ol>
                        </details>
                    </section>

                    <section class="card check-panel">
                        <h2>Conferir cartela</h2>
                        <p class="muted small-text">
                            Digite o código impresso na cartela. A conferência usa apenas a regra e as bolas deste prêmio e <strong>não encerra a rodada automaticamente</strong>.
                        </p>

                        <form id="check-card-form" class="copy-row">
                            <input
                                type="text"
                                id="check-card-code"
                                placeholder="Código (ex.: 001-K7M4)"
                                autocomplete="off"
                                required
                            >
                            <button type="submit" id="btn-check-card" class="btn btn-primary">Conferir</button>
                        </form>

                        <div id="check-result-box" class="check-result hidden"></div>

                        <div class="verifications-box">
                            <h3>Ganhadores e empates deste prêmio</h3>
                            <div id="verifications-list" class="stack-sm">
                                <p class="muted empty-hint">Nenhuma cartela vencedora conferida neste prêmio.</p>
                            </div>
                        </div>

                        <details id="card-codes-details" class="details-box hidden">
                            <summary>Ver lista de códigos das cartelas (<span id="card-codes-count">0</span>)</summary>
                            <div id="card-codes-list" class="code-chips"></div>
                        </details>
                    </section>
                </div>

                <!-- Faixa ilustrativa discreta abaixo dos controles principais do sorteio -->
                <div id="draw-illustration-strip" class="draw-illustration-strip">
                    <img
                        src="img/Bingando_05_Sorteio.webp"
                        alt="Globo de sorteio do Bingando com a família reunida"
                        class="draw-illustration-img"
                        loading="lazy"
                    >
                </div>

                <!-- Lista discreta de todos os prêmios (progresso e resultados anteriores preservados) -->
                <details id="all-prizes-progress-details" class="card details-card hidden">
                    <summary><strong>Ver todos os prêmios e ganhadores anteriores</strong></summary>
                    <div id="all-prizes-progress-list" class="stack-sm" style="margin-top: 12px;"></div>
                </details>
            </section>

            <!-- ETAPA 6: LINKS OPCIONAIS (recolhida por padrão, abaixo do quadro e controles) -->
            <section class="card optional-links-card">
                <p class="optional-links-notice"><strong>Você pode jogar sem usar estes links.</strong></p>
                <details id="optional-links-details" class="details-box" style="margin-top: 8px;">
                    <summary><strong>Links opcionais</strong> (compartilhar com jogadores ou recuperar sala em outro aparelho)</summary>

                    <div class="stack-md" style="margin-top: 12px;">
                        <div class="copy-group">
                            <label for="public-url-input">Link dos jogadores (somente leitura)</label>
                            <p class="muted small-text" style="margin: 0;">Qualquer pessoa com este link acompanha o sorteio ao vivo sem poder sortear ou mexer na sala.</p>
                            <div class="copy-row">
                                <input type="text" id="public-url-input" value="<?= Security::e($publicUrl) ?>" readonly>
                                <button type="button" id="btn-copy-public-url" class="btn btn-secondary btn-sm">Copiar link</button>
                                <a href="<?= Security::e($publicUrl) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline btn-sm">Abrir painel</a>
                            </div>
                        </div>

                        <div id="private-links-wrap" class="private-links-box">
                            <div class="private-warning-pill">Não compartilhe com os jogadores</div>
                            <div class="copy-group">
                                <label for="recovery-key-input">Chave privada do organizador <span class="danger-inline">(Não compartilhe com os jogadores)</span></label>
                                <div class="copy-row">
                                    <input type="text" id="recovery-key-input" readonly placeholder="Salva apenas na criação desta sala">
                                    <button type="button" id="btn-copy-key" class="btn btn-outline btn-sm">Copiar chave</button>
                                </div>
                            </div>
                            <div class="copy-group">
                                <label for="recovery-url-input">Link privado de recuperação <span class="danger-inline">(Não compartilhe com os jogadores)</span></label>
                                <div class="copy-row">
                                    <input type="text" id="recovery-url-input" readonly placeholder="Salvo apenas na criação desta sala">
                                    <button type="button" id="btn-copy-recovery-url" class="btn btn-outline btn-sm">Copiar link privado</button>
                                </div>
                            </div>
                            <p id="private-links-hint" class="muted small-text" style="margin: 0;">
                                Por segurança, o servidor armazena apenas o hash desta chave e nunca a exibe no PDF nem no painel dos jogadores.
                            </p>
                        </div>
                    </div>
                </details>
            </section>
        <?php endif; ?>
    </main>

    <?php renderGambareFooter('Bingando — Modo com internet • Seu progresso fica salvo no servidor a cada bola.'); ?>

    <?php if ($isAuthorized): ?>
        <script src="assets/js/organizer.js"></script>
    <?php endif; ?>
</body>
</html>
