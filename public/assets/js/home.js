'use strict';

(function () {
    const homeAlert = document.getElementById('home-alert') || document.getElementById('gate-alert');
    const recoverForm = document.getElementById('recover-room-form') || document.getElementById('gate-recover-form');

    const stepOpening = document.getElementById('step-opening');
    const stepMode = document.getElementById('step-mode');
    const stepSetup = document.getElementById('step-setup');

    const btnEnterGame = document.getElementById('btn-enter-game');
    const btnBackOpening = document.getElementById('btn-back-opening');
    const btnBackMode = document.getElementById('btn-back-mode');
    const btnChooseOnline = document.getElementById('btn-choose-online');
    const btnChooseOffline = document.getElementById('btn-choose-offline');

    const elResumeBox = document.getElementById('resume-local-box');
    const elResumeSummary = document.getElementById('resume-local-summary');

    const elSetupModePill = document.getElementById('setup-mode-pill');
    const formSetup = document.getElementById('bingo-setup-form');
    const inputSetupTitle = document.getElementById('setup-title');
    const inputPrizeCount = document.getElementById('setup-prize-count');
    const btnPrizeMinus = document.getElementById('btn-prize-minus');
    const btnPrizePlus = document.getElementById('btn-prize-plus');
    const elPrizesContainer = document.getElementById('setup-prizes-container');
    const btnContinueCards = document.getElementById('btn-continue-cards');

    let selectedPlayMode = null; // 'online' | 'offline'
    let currentPrizeCount = 1;
    let prizeDrafts = [createEmptyPrizeDraft()];

    function createEmptyPrizeDraft() {
        return {
            description: '',
            game_mode: null, // SEM opção pré-selecionada!
            rules: { horizontal: true, vertical: true, diagonal: true },
        };
    }

    function showAlert(message, type) {
        if (!homeAlert) return;
        homeAlert.textContent = message;
        homeAlert.className = 'alert alert-' + (type || 'info');
        if (typeof homeAlert.scrollIntoView === 'function') {
            homeAlert.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
    }

    function hideAlert() {
        if (!homeAlert) return;
        homeAlert.className = 'alert hidden';
        homeAlert.textContent = '';
    }

    function updateOfflineLinkNotices() {
        const isOffline = (typeof navigator !== 'undefined' && navigator.onLine === false);
        const notes = document.querySelectorAll('.offline-links-hint');
        for (let i = 0; i < notes.length; i++) {
            notes[i].classList.toggle('hidden', !isOffline);
        }
    }

    function showStep(stepName) {
        hideAlert();
        if (stepOpening) stepOpening.classList.toggle('hidden', stepName !== 'opening');
        if (stepMode) stepMode.classList.toggle('hidden', stepName !== 'mode');
        if (stepSetup) stepSetup.classList.toggle('hidden', stepName !== 'setup');
        try { window.scrollTo({ top: 0, behavior: 'smooth' }); } catch (_) {}
    }

    function capturePrizeDraftsFromDom() {
        if (!elPrizesContainer) return;
        for (let i = 0; i < prizeDrafts.length; i++) {
            const descEl = document.getElementById('prize-desc-' + i);
            const rQuina = document.getElementById('prize-mode-quina-' + i);
            const rFull = document.getElementById('prize-mode-full-' + i);
            const cbH = document.getElementById('prize-h-' + i);
            const cbV = document.getElementById('prize-v-' + i);
            const cbD = document.getElementById('prize-d-' + i);
            if (!descEl) continue;

            prizeDrafts[i].description = descEl.value;
            if (rQuina && rQuina.checked) prizeDrafts[i].game_mode = 'quina';
            else if (rFull && rFull.checked) prizeDrafts[i].game_mode = 'full_card';
            else prizeDrafts[i].game_mode = null;

            prizeDrafts[i].rules = {
                horizontal: Boolean(cbH && cbH.checked),
                vertical: Boolean(cbV && cbV.checked),
                diagonal: Boolean(cbD && cbD.checked),
            };
        }
    }

    function renderPrizeFields() {
        if (!elPrizesContainer) return;
        elPrizesContainer.innerHTML = '';

        prizeDrafts.forEach(function (draft, idx) {
            const num = idx + 1;
            const block = document.createElement('fieldset');
            block.className = 'prize-config-card';

            const legend = document.createElement('legend');
            legend.textContent = num + 'º prêmio';
            block.appendChild(legend);

            // Descrição
            const descField = document.createElement('div');
            descField.className = 'field';
            const descLabel = document.createElement('label');
            descLabel.htmlFor = 'prize-desc-' + idx;
            descLabel.textContent = 'O que será sorteado neste prêmio?';
            const descInput = document.createElement('input');
            descInput.type = 'text';
            descInput.id = 'prize-desc-' + idx;
            descInput.maxLength = 160;
            descInput.placeholder = 'Ex.: Caixa de chocolates, Cafeteira, Cesta de café';
            descInput.value = draft.description;
            descInput.required = true;
            descInput.addEventListener('input', function () {
                prizeDrafts[idx].description = descInput.value;
            });
            descField.appendChild(descLabel);
            descField.appendChild(descInput);
            block.appendChild(descField);

            // Regra (Quina ou Cartela cheia — sem opção pré-selecionada!)
            const modeLabel = document.createElement('div');
            modeLabel.className = 'prize-sublabel';
            modeLabel.textContent = 'Como vencer este prêmio? (escolha obrigatória)';
            block.appendChild(modeLabel);

            const radiosWrap = document.createElement('div');
            radiosWrap.className = 'mode-options';

            const optQuina = document.createElement('label');
            optQuina.className = 'mode-option';
            const rQuina = document.createElement('input');
            rQuina.type = 'radio';
            rQuina.name = 'prize_mode_' + idx;
            rQuina.id = 'prize-mode-quina-' + idx;
            rQuina.value = 'quina';
            rQuina.checked = (draft.game_mode === 'quina');
            const quinaBody = document.createElement('div');
            quinaBody.className = 'mode-option-body';
            quinaBody.innerHTML = '<strong>Quina</strong><span class="muted small-text">Linha, coluna ou diagonal completa.</span>';
            optQuina.appendChild(rQuina);
            optQuina.appendChild(quinaBody);

            const optFull = document.createElement('label');
            optFull.className = 'mode-option';
            const rFull = document.createElement('input');
            rFull.type = 'radio';
            rFull.name = 'prize_mode_' + idx;
            rFull.id = 'prize-mode-full-' + idx;
            rFull.value = 'full_card';
            rFull.checked = (draft.game_mode === 'full_card');
            const fullBody = document.createElement('div');
            fullBody.className = 'mode-option-body';
            fullBody.innerHTML = '<strong>Cartela cheia</strong><span class="muted small-text">Todos os 24 números marcados.</span>';
            optFull.appendChild(rFull);
            optFull.appendChild(fullBody);

            radiosWrap.appendChild(optQuina);
            radiosWrap.appendChild(optFull);
            block.appendChild(radiosWrap);

            // Direções válidas: exibidas SOMENTE quando escolher Quina
            const dirsBox = document.createElement('div');
            dirsBox.className = 'quina-dirs-inline' + (draft.game_mode === 'quina' ? '' : ' hidden');
            dirsBox.id = 'prize-dirs-' + idx;

            const dirsTitle = document.createElement('span');
            dirsTitle.className = 'small-text';
            dirsTitle.innerHTML = '<strong>Direções válidas para esta Quina:</strong>';
            dirsBox.appendChild(dirsTitle);

            const dirDefs = [
                { key: 'horizontal', id: 'prize-h-' + idx, text: 'Horizontal (linha)' },
                { key: 'vertical', id: 'prize-v-' + idx, text: 'Vertical (coluna)' },
                { key: 'diagonal', id: 'prize-d-' + idx, text: 'Diagonais principais (↖↘ e ↗↙)' },
            ];
            dirDefs.forEach(function (d) {
                const lbl = document.createElement('label');
                lbl.className = 'checkbox-row';
                const cb = document.createElement('input');
                cb.type = 'checkbox';
                cb.id = d.id;
                cb.checked = Boolean(draft.rules[d.key]);
                cb.addEventListener('change', function () {
                    prizeDrafts[idx].rules[d.key] = cb.checked;
                });
                const sp = document.createElement('span');
                sp.textContent = d.text;
                lbl.appendChild(cb);
                lbl.appendChild(sp);
                dirsBox.appendChild(lbl);
            });

            rQuina.addEventListener('change', function () {
                if (rQuina.checked) {
                    prizeDrafts[idx].game_mode = 'quina';
                    dirsBox.classList.remove('hidden');
                }
            });
            rFull.addEventListener('change', function () {
                if (rFull.checked) {
                    prizeDrafts[idx].game_mode = 'full_card';
                    dirsBox.classList.add('hidden');
                }
            });

            block.appendChild(dirsBox);
            elPrizesContainer.appendChild(block);
        });
    }

    function applyPrizeCount(newCountRaw) {
        capturePrizeDraftsFromDom();
        let nextCount = parseInt(newCountRaw, 10);
        if (isNaN(nextCount)) nextCount = currentPrizeCount;
        if (nextCount < 1) nextCount = 1;
        if (nextCount > 20) nextCount = 20;

        if (nextCount < currentPrizeCount) {
            const removed = prizeDrafts.slice(nextCount);
            const hasFilled = removed.some(function (p) {
                return (p.description && p.description.trim() !== '') || p.game_mode !== null;
            });
            if (hasFilled) {
                const ok = window.confirm(
                    'Você diminuiu para ' + nextCount + ' prêmio(s). Os prêmios já preenchidos acima disso (' +
                    (nextCount + 1) + 'º até ' + currentPrizeCount + 'º) serão removidos. Deseja continuar?'
                );
                if (!ok) {
                    if (inputPrizeCount) inputPrizeCount.value = String(currentPrizeCount);
                    return;
                }
            }
            prizeDrafts = prizeDrafts.slice(0, nextCount);
        } else if (nextCount > currentPrizeCount) {
            while (prizeDrafts.length < nextCount) {
                prizeDrafts.push(createEmptyPrizeDraft());
            }
        }

        currentPrizeCount = nextCount;
        if (inputPrizeCount) inputPrizeCount.value = String(currentPrizeCount);
        renderPrizeFields();
    }

    async function recoverWithKey(rawKey) {
        const key = (rawKey || '').trim();
        if (!key) {
            showAlert('Informe a chave privada ou o link de recuperação da sala.', 'warning');
            return;
        }

        const btn = recoverForm ? recoverForm.querySelector('button[type="submit"]') : null;
        if (btn) btn.disabled = true;
        showAlert('Validando acesso privado no servidor...', 'info');

        try {
            const resp = await fetch('api.php?action=recover_room', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ access_key: key }),
            });
            const data = await resp.json();

            if (!resp.ok || !data.ok) {
                showAlert(data.error || 'Não foi possível recuperar a sala.', 'error');
                if (btn) btn.disabled = false;
                return;
            }

            // Mantém a chave na sessão do navegador para a seção recolhida "Links opcionais"
            try {
                const base = window.location.origin + window.location.pathname.replace(/\/[^/]*$/, '');
                sessionStorage.setItem(
                    'bingo_room_access_' + data.public_code,
                    JSON.stringify({
                        access_key: key.indexOf('#recuperar=') >= 0 ? decodeURIComponent(key.split('#recuperar=')[1]) : key,
                        recovery_url: base + '/index.php#recuperar=' + encodeURIComponent(
                            key.indexOf('#recuperar=') >= 0 ? decodeURIComponent(key.split('#recuperar=')[1]) : key
                        ),
                    })
                );
            } catch (_) {}

            window.location.href = data.organizer_url;
        } catch (_) {
            showAlert('Erro de conexão ao tentar recuperar a sala online. Verifique sua internet.', 'error');
            if (btn) btn.disabled = false;
        }
    }

    // Recuperação automática quando aberto via link privado (#recuperar=...)
    if (window.location.hash && window.location.hash.indexOf('#recuperar=') === 0) {
        const rawKey = decodeURIComponent(window.location.hash.slice('#recuperar='.length));
        try {
            window.history.replaceState(null, document.title, window.location.pathname + window.location.search);
        } catch (_) {}
        recoverWithKey(rawKey);
        return;
    }

    // Navegação entre etapas do fluxo guiado
    if (btnEnterGame) {
        btnEnterGame.addEventListener('click', function () {
            showStep('mode');
        });
    }
    if (btnBackOpening) {
        btnBackOpening.addEventListener('click', function () {
            showStep('opening');
        });
    }
    if (btnBackMode) {
        btnBackMode.addEventListener('click', function () {
            showStep('mode');
        });
    }

    if (btnChooseOnline) {
        btnChooseOnline.addEventListener('click', function () {
            if (typeof navigator !== 'undefined' && navigator.onLine === false) {
                showAlert('Você está sem internet no momento. Escolha "Jogar sem internet" para rodar neste aparelho.', 'warning');
                return;
            }
            selectedPlayMode = 'online';
            if (elSetupModePill) {
                elSetupModePill.textContent = 'Modo com internet • Passo 2 de 3';
                elSetupModePill.className = 'badge badge-mode-confirmed';
            }
            renderPrizeFields();
            showStep('setup');
            if (inputSetupTitle) inputSetupTitle.focus();
        });
    }

    if (btnChooseOffline) {
        btnChooseOffline.addEventListener('click', function () {
            if (typeof indexedDB === 'undefined') {
                showAlert('Este navegador não oferece suporte ao armazenamento local (IndexedDB) necessário para jogar sem internet.', 'error');
                return;
            }
            selectedPlayMode = 'offline';
            if (elSetupModePill) {
                elSetupModePill.textContent = 'Modo sem internet (neste aparelho) • Passo 2 de 3';
                elSetupModePill.className = 'badge badge-local-mode';
            }
            renderPrizeFields();
            showStep('setup');
            if (inputSetupTitle) inputSetupTitle.focus();
        });
    }

    if (btnPrizeMinus) {
        btnPrizeMinus.addEventListener('click', function () {
            applyPrizeCount(currentPrizeCount - 1);
        });
    }
    if (btnPrizePlus) {
        btnPrizePlus.addEventListener('click', function () {
            applyPrizeCount(currentPrizeCount + 1);
        });
    }
    if (inputPrizeCount) {
        inputPrizeCount.addEventListener('change', function () {
            applyPrizeCount(inputPrizeCount.value);
        });
    }

    if (formSetup) {
        formSetup.addEventListener('submit', async function (ev) {
            ev.preventDefault();
            hideAlert();
            capturePrizeDraftsFromDom();

            const title = (inputSetupTitle ? inputSetupTitle.value : '').trim();
            if (!title) {
                showAlert('Informe o título do seu bingo para continuar.', 'warning');
                if (inputSetupTitle) inputSetupTitle.focus();
                return;
            }

            // Validação amigável prêmio a prêmio antes de avançar
            for (let i = 0; i < prizeDrafts.length; i++) {
                const n = i + 1;
                const p = prizeDrafts[i];
                if (!p.description || !p.description.trim()) {
                    showAlert('Preencha a descrição do ' + n + 'º prêmio.', 'warning');
                    const el = document.getElementById('prize-desc-' + i);
                    if (el) el.focus();
                    return;
                }
                if (p.game_mode !== 'quina' && p.game_mode !== 'full_card') {
                    showAlert('Escolha Quina ou Cartela cheia para o ' + n + 'º prêmio.', 'warning');
                    return;
                }
                if (p.game_mode === 'quina' && !p.rules.horizontal && !p.rules.vertical && !p.rules.diagonal) {
                    showAlert('No ' + n + 'º prêmio (Quina), marque pelo menos uma direção válida.', 'warning');
                    return;
                }
            }

            const prizesPayload = prizeDrafts.map(function (p) {
                return {
                    description: p.description.trim(),
                    game_mode: p.game_mode,
                    rules: {
                        horizontal: Boolean(p.rules.horizontal),
                        vertical: Boolean(p.rules.vertical),
                        diagonal: Boolean(p.rules.diagonal),
                    },
                };
            });

            if (selectedPlayMode === 'offline') {
                const DB = window.BingandoLocalDB;
                const Rules = window.BingandoLocalRules;
                if (!DB || !Rules) {
                    showAlert('Módulo do modo offline não carregou. Recarregue a página.', 'error');
                    return;
                }
                btnContinueCards.disabled = true;
                btnContinueCards.textContent = 'Preparando bingo local...';
                try {
                    const existing = await DB.loadActiveRound();
                    if (existing && Rules.hasRoundProgress(existing)) {
                        const ok = window.confirm(
                            'Já existe um bingo local salvo neste aparelho ("' + existing.title + '"). ' +
                            'Deseja iniciar um novo bingo e substituir o anterior? (Se preferir, cancele e use "Retomar um bingo".)'
                        );
                        if (!ok) {
                            btnContinueCards.disabled = false;
                            btnContinueCards.textContent = 'Continuar para cartelas';
                            return;
                        }
                    }
                    const freshRound = Rules.createConfiguredRound(title, prizesPayload);
                    await DB.saveActiveRound(freshRound);
                    window.location.href = 'local.php?etapa=cartelas';
                } catch (err) {
                    showAlert(err.message || 'Erro ao salvar configuração do bingo local.', 'error');
                    btnContinueCards.disabled = false;
                    btnContinueCards.textContent = 'Continuar para cartelas';
                }
                return;
            }

            // Modo online (PHP/MySQL)
            if (typeof navigator !== 'undefined' && navigator.onLine === false) {
                showAlert('Sem conexão com a internet. Volte e escolha "Jogar sem internet" para rodar neste aparelho.', 'warning');
                return;
            }

            btnContinueCards.disabled = true;
            btnContinueCards.textContent = 'Criando sala online...';
            try {
                const resp = await fetch('api.php?action=create_room', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        title: title,
                        prizes: prizesPayload,
                    }),
                });
                const data = await resp.json();
                if (!resp.ok || !data.ok) {
                    showAlert(data.error || 'Não foi possível criar a sala online.', 'error');
                    btnContinueCards.disabled = false;
                    btnContinueCards.textContent = 'Continuar para cartelas';
                    return;
                }

                try {
                    sessionStorage.setItem(
                        'bingo_room_access_' + data.public_code,
                        JSON.stringify({
                            access_key: data.access_key,
                            recovery_url: data.recovery_url,
                        })
                    );
                } catch (_) {}

                window.location.href = data.organizer_url + '&etapa=cartelas';
            } catch (_) {
                showAlert('Falha de conexão ao criar a sala online. Verifique sua internet ou use o modo sem internet.', 'error');
                btnContinueCards.disabled = false;
                btnContinueCards.textContent = 'Continuar para cartelas';
            }
        });
    }

    if (recoverForm) {
        recoverForm.addEventListener('submit', function (ev) {
            ev.preventDefault();
            const input = document.getElementById('access-key') || document.getElementById('gate-access-key');
            recoverWithKey(input ? input.value : '');
        });
    }

    // Carrega publicações recentes de forma assíncrona apenas na tela de abertura
    function loadInstagramRecentPosts() {
        const section = document.getElementById('instagram-feed-section');
        const grid = document.getElementById('instagram-feed-grid');
        const subtitle = document.getElementById('instagram-feed-subtitle');
        if (!section || !grid) return;

        if (typeof navigator !== 'undefined' && navigator.onLine === false) {
            section.classList.add('hidden');
            return;
        }

        let controller = null;
        let timerId = null;
        const fetchOpts = { cache: 'no-store' };
        if (typeof AbortController === 'function') {
            controller = new AbortController();
            fetchOpts.signal = controller.signal;
            timerId = window.setTimeout(function () {
                try { controller.abort(); } catch (_) {}
            }, 5000);
        }

        fetch('api.php?action=instagram_posts', fetchOpts)
            .then(function (resp) {
                if (!resp.ok) throw new Error('HTTP ' + resp.status);
                return resp.json();
            })
            .then(function (data) {
                if (!data || !data.ok || !data.visible || !Array.isArray(data.posts) || data.posts.length === 0) {
                    section.classList.add('hidden');
                    return;
                }

                if (subtitle) {
                    subtitle.textContent = data.profile_handle
                        ? ('Últimas novidades de @' + data.profile_handle + ' no Instagram')
                        : 'Últimas novidades oficiais no Instagram';
                }

                grid.innerHTML = '';
                let renderedCount = 0;

                data.posts.slice(0, 3).forEach(function (post) {
                    if (!post || !post.image_url || !post.permalink) return;

                    const article = document.createElement('article');
                    article.className = 'instagram-post-card';

                    const mediaWrap = document.createElement('div');
                    mediaWrap.className = 'instagram-post-media';

                    const img = document.createElement('img');
                    img.src = post.image_url;
                    img.alt = post.caption_short || 'Publicação recente da Gambare';
                    img.loading = 'lazy';
                    img.decoding = 'async';
                    img.addEventListener('error', function () {
                        article.remove();
                        if (grid.children.length === 0) section.classList.add('hidden');
                    });
                    mediaWrap.appendChild(img);

                    if (post.is_reel || post.is_carousel) {
                        const badge = document.createElement('span');
                        badge.className = 'instagram-media-badge';
                        badge.textContent = post.is_reel ? 'Reel' : 'Carrossel';
                        mediaWrap.appendChild(badge);
                    }

                    const body = document.createElement('div');
                    body.className = 'instagram-post-body';

                    const caption = document.createElement('p');
                    caption.className = 'instagram-post-caption';
                    caption.textContent = post.caption_short || 'Confira esta novidade no Instagram da Gambare.';

                    const link = document.createElement('a');
                    link.href = post.permalink;
                    link.target = '_blank';
                    link.rel = 'noopener noreferrer';
                    link.className = 'btn btn-outline instagram-post-btn';
                    link.textContent = 'Ver no Instagram';

                    body.appendChild(caption);
                    body.appendChild(link);
                    article.appendChild(mediaWrap);
                    article.appendChild(body);
                    grid.appendChild(article);
                    renderedCount++;
                });

                section.classList.toggle('hidden', renderedCount === 0);
            })
            .catch(function () {
                section.classList.add('hidden');
            })
            .finally(function () {
                if (timerId !== null) window.clearTimeout(timerId);
            });
    }

    // Verifica se existe um bingo local salvo no IndexedDB para mostrar "Retomar um bingo"
    if (elResumeBox && window.BingandoLocalDB && window.BingandoLocalRules) {
        window.BingandoLocalDB.loadActiveRound().then(function (raw) {
            if (!raw) return;
            const round = window.BingandoLocalRules.normalizeRound(raw);
            if (!window.BingandoLocalRules.hasRoundProgress(round)) return;
            const cur = round.current_prize_order || 1;
            const tot = Math.max(1, round.prizes.length || 1);
            const balls = round.drawn_balls ? round.drawn_balls.length : 0;
            const statusText = round.status === 'finished' ? 'encerrado' : ('Prêmio ' + cur + ' de ' + tot + ' • ' + balls + ' bola(s)');
            if (elResumeSummary) {
                elResumeSummary.textContent = '"' + round.title + '" (' + statusText + ')';
            }
            elResumeBox.classList.remove('hidden');
        }).catch(function () {});
    }

    // Atalho opcional por hash (#modo)
    if (window.location.hash === '#modo' && stepMode) {
        showStep('mode');
    }

    if (document.getElementById('instagram-feed-section')) {
        window.setTimeout(loadInstagramRecentPosts, 0);
    }

    updateOfflineLinkNotices();
    window.addEventListener('online', updateOfflineLinkNotices);
    window.addEventListener('offline', updateOfflineLinkNotices);
})();
