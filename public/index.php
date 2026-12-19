<?php
declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_brand.php';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bingando — Diversão em família</title>
    <?php renderBrandFavicon(); ?>
    <?php renderPwaHeadTags(); ?>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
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
                <span id="pwa-offline-status" class="badge pwa-status-loading">Preparando modo sem internet...</span>
            </div>
        </div>
    </header>

    <main class="container page-home">
        <div id="home-alert" class="alert hidden" role="alert"></div>

        <!-- ETAPA 1: ABERTURA (limpa, sem configurações técnicas) -->
        <section id="step-opening" class="stack-lg">
            <article class="card opening-hero-card">
                <div class="opening-art-wrap">
                    <img
                        src="img/Bingando_Tela_Inicial_WhatsApp.webp"
                        alt="Família jogando Bingando em casa com o logo da Gambare e QR Code do WhatsApp"
                        class="opening-art-img"
                        loading="eager"
                    >
                </div>

                <div class="opening-hero-body">
                    <h2 class="opening-title">Bingando – Diversão em família</h2>
                    <p class="opening-desc">
                        Organize seu bingo em minutos: escolha os prêmios, gere cartelas para imprimir e sorteie as bolas com conferência rápida — com ou sem internet.
                    </p>
                    <button type="button" id="btn-enter-game" class="btn btn-primary btn-xl opening-cta">
                        Entrar no jogo
                    </button>
                </div>
            </article>

            <!-- Apresentação da Gambare + Publicações recentes (apenas na abertura) -->
            <div class="gambare-promo-area">
                <?php renderGambareServicesCard('', 'gambare-services-home'); ?>

                <section id="instagram-feed-section" class="card instagram-feed-section hidden" aria-labelledby="instagram-feed-title">
                    <div class="card-header-row">
                        <div>
                            <h2 id="instagram-feed-title">Publicações recentes da Gambare</h2>
                            <p id="instagram-feed-subtitle" class="muted small-text" style="margin: 2px 0 0;"></p>
                        </div>
                    </div>
                    <div id="instagram-feed-grid" class="instagram-feed-grid"></div>
                </section>
            </div>

            <!-- Instalação opcional no celular (recolhida, sem pop-up) -->
            <section class="card install-card-compact">
                <div class="card-header-row">
                    <span class="small-text"><strong>Quer usar como aplicativo no celular?</strong></span>
                    <button type="button" id="btn-pwa-install" class="btn btn-secondary btn-sm hidden">
                        Instalar aplicativo
                    </button>
                </div>
                <details class="details-box" style="margin-top: 6px;">
                    <summary>Como instalar no Android (Chrome) e no iPhone (Safari)</summary>
                    <p id="pwa-install-hint" class="small-text muted" style="margin: 8px 0;">
                        Instale com internet e aguarde o selo <strong>“Pronto para jogar sem internet”</strong> no topo antes de ativar o modo avião.
                    </p>
                    <div class="install-steps">
                        <div>
                            <strong>Android (Google Chrome):</strong>
                            <ol>
                                <li>Abra o Bingando no Chrome com internet e aguarde “Pronto para jogar sem internet”.</li>
                                <li>Toque em <strong>Instalar aplicativo</strong> acima ou no menu <strong>⋮ → Instalar aplicativo</strong>.</li>
                            </ol>
                        </div>
                        <div>
                            <strong>iPhone (Safari):</strong>
                            <ol>
                                <li>Abra o Bingando no <strong>Safari</strong> com internet e aguarde “Pronto para jogar sem internet”.</li>
                                <li>Toque em <strong>Compartilhar ↑ → Adicionar à Tela de Início → Adicionar</strong>.</li>
                            </ol>
                        </div>
                    </div>
                </details>
            </section>
        </section>

        <!-- ETAPA 2: ESCOLHA DO MODO -->
        <section id="step-mode" class="stack-md hidden" aria-labelledby="mode-step-title">
            <div class="wizard-nav-row">
                <button type="button" id="btn-back-opening" class="btn btn-outline btn-sm">← Voltar</button>
                <span class="step-indicator">Passo 1 de 3</span>
            </div>

            <div class="card">
                <div class="step-illustration-wrap">
                    <img
                        src="img/Bingando_02_Escolha_Modo.webp"
                        alt="Mãe e filho escolhendo como jogar Bingando no celular"
                        class="step-illustration-img"
                        loading="lazy"
                    >
                </div>
                <h2 id="mode-step-title" class="step-heading">Como você quer jogar?</h2>
                <p class="muted" style="margin-top: 0;">Escolha o modo ideal para a sua reunião. A partida não muda de modo sozinha se a internet oscilar.</p>

                <div class="grid-two mode-choice-grid">
                    <div class="mode-choice-card">
                        <h3>Jogar com internet</h3>
                        <p class="muted">
                            Crie uma sala e, se quiser, compartilhe um link para as pessoas acompanharem o sorteio em outros aparelhos ou numa TV.
                        </p>
                        <button type="button" id="btn-choose-online" class="btn btn-primary btn-lg mode-choice-btn">
                            Jogar com internet
                        </button>
                    </div>

                    <div class="mode-choice-card">
                        <h3>Jogar sem internet</h3>
                        <p class="muted">
                            Jogue neste aparelho com cartelas e histórico salvos nele. Outros aparelhos não acompanham ao vivo.
                        </p>
                        <button type="button" id="btn-choose-offline" class="btn btn-secondary btn-lg mode-choice-btn">
                            Jogar sem internet
                        </button>
                    </div>
                </div>

                <!-- Opção secundária: Retomar um bingo local salvo -->
                <div id="resume-local-box" class="resume-box hidden">
                    <div class="resume-box-info">
                        <strong>Retomar um bingo salvo neste aparelho</strong>
                        <span id="resume-local-summary" class="muted small-text"></span>
                    </div>
                    <a href="local.php" id="btn-resume-local" class="btn btn-outline">
                        Retomar um bingo
                    </a>
                </div>

                <!-- Acesso discreto à recuperação de sala online -->
                <details id="recover-online-details" class="details-box" style="margin-top: 14px;">
                    <summary>Recuperar uma sala online já criada</summary>
                    <p class="muted small-text" style="margin: 8px 0;">
                        Cole a chave privada ou o link privado de recuperação que você guardou ao criar sua sala online.
                    </p>
                    <form id="recover-room-form" class="stack-sm">
                        <div class="field">
                            <label for="access-key">Chave privada ou link de recuperação</label>
                            <textarea
                                id="access-key"
                                name="access_key"
                                rows="2"
                                placeholder="Cole aqui a chave privada ou o link de recuperação"
                                required
                            ></textarea>
                        </div>
                        <div>
                            <button type="submit" id="btn-recover-room" class="btn btn-secondary">
                                Recuperar sala online
                            </button>
                        </div>
                    </form>
                </details>
            </div>
        </section>

        <!-- ETAPA 3: CONFIGURAÇÃO DO BINGO (Título + Quantidade de prêmios + Regras por prêmio) -->
        <section id="step-setup" class="stack-md hidden" aria-labelledby="setup-step-title">
            <div class="wizard-nav-row">
                <button type="button" id="btn-back-mode" class="btn btn-outline btn-sm">← Trocar modo</button>
                <span id="setup-mode-pill" class="badge badge-setup">Passo 2 de 3</span>
            </div>

            <div class="card">
                <div class="step-illustration-wrap">
                    <img
                        src="img/Bingando_03_Configuracao.webp"
                        alt="Caderno e presentes preparados para cadastrar os prêmios do Bingando"
                        class="step-illustration-img"
                        loading="lazy"
                    >
                </div>
                <h2 id="setup-step-title" class="step-heading">Configure o seu bingo</h2>
                <p class="muted" style="margin-top: 0;">
                    Defina o nome do evento e cada prêmio da festa. O centro livre da cartela já conta como marcado em todas as regras.
                </p>

                <form id="bingo-setup-form" class="stack-md" novalidate>
                    <div class="field">
                        <label for="setup-title">Título do seu bingo</label>
                        <input
                            type="text"
                            id="setup-title"
                            maxlength="120"
                            placeholder="Ex.: Bingo de Domingo em Família"
                            value=""
                            required
                        >
                    </div>

                    <div class="field">
                        <label for="setup-prize-count">Quantos prêmios?</label>
                        <div class="stepper-row">
                            <button type="button" id="btn-prize-minus" class="btn btn-outline stepper-btn" aria-label="Diminuir quantidade de prêmios">−</button>
                            <input type="number" id="setup-prize-count" min="1" max="20" value="1" required>
                            <button type="button" id="btn-prize-plus" class="btn btn-outline stepper-btn" aria-label="Aumentar quantidade de prêmios">+</button>
                            <span class="muted small-text">Cada prêmio é uma rodada independente usando as mesmas cartelas.</span>
                        </div>
                    </div>

                    <div id="setup-prizes-container" class="stack-md"></div>

                    <button type="submit" id="btn-continue-cards" class="btn btn-primary btn-xl">
                        Continuar para cartelas
                    </button>
                </form>
            </div>
        </section>
    </main>

    <?php renderGambareFooter('Bingando — Diversão em família • Uso recreativo, sem apostas e sem cadastro de jogadores.'); ?>

    <script src="assets/js/local-db.js"></script>
    <script src="assets/js/local-rules.js"></script>
    <script src="assets/js/pwa.js"></script>
    <script src="assets/js/home.js"></script>
</body>
</html>
