'use strict';

(function () {
    const body = document.body;
    const publicCode = body.dataset.publicCode || '';
    let csrfToken = body.dataset.csrfToken || '';
    const pdfUrl = body.dataset.pdfUrl || ('pdf.php?sala=' + encodeURIComponent(publicCode));
    const logoUrl = body.dataset.logoUrl || '';

    if (body.dataset.authorized !== '1' || !publicCode) {
        return;
    }

    const PENDING_DRAW_KEY = 'bingo_pending_draw_' + publicCode;
    const ACCESS_KEY_STORAGE = 'bingo_room_access_' + publicCode;
    const LEGACY_ACCESS_KEY_STORAGE = 'bingo_new_access_' + publicCode;

    const urlParams = new URLSearchParams(window.location.search);
    let preferredStep = urlParams.get('etapa') === 'cartelas' ? 'cards' : 'auto';

    let currentState = null;
    let isDrawing = false;
    let isAdvancingPrize = false;

    const elAlert = document.getElementById('org-alert');
    const elRoomTitle = document.getElementById('header-room-title');
    const elStatusBadge = document.getElementById('header-status-badge');
    const elModeBadge = document.getElementById('header-mode-badge');

    const elLegacyModeCard = document.getElementById('legacy-mode-card');
    const formLegacyRules = document.getElementById('legacy-rules-form');

    const elStepCards = document.getElementById('step-cards');
    const elStepDraw = document.getElementById('step-draw');

    // Etapa 4: Cartelas
    const elCardsPrizesInfo = document.getElementById('cards-step-prizes-info');
    const elCardsLockBadge = document.getElementById('cards-lock-badge');
    const elCardsStatusSummary = document.getElementById('cards-status-summary');
    const formGenerateCards = document.getElementById('generate-cards-form');
    const inputCardsQuantity = document.getElementById('cards-quantity');
    const btnGenerateCards = document.getElementById('btn-generate-cards');
    const btnDownloadPdf = document.getElementById('btn-download-pdf');
    const btnGoToDraw = document.getElementById('btn-go-to-draw');

    // Etapa 5: Sorteio
    const elPrizeProgress = document.getElementById('prize-progress-label');
    const elPrizeDesc = document.getElementById('prize-description-heading');
    const elPrizeRuleDetail = document.getElementById('prize-rule-detail');
    const btnReprintPdfTop = document.getElementById('btn-reprint-pdf-top');
    const btnEditCardsBeforeStart = document.getElementById('btn-edit-cards-before-start');

    const elFinalSummaryCard = document.getElementById('final-summary-card');
    const elFinalSummaryList = document.getElementById('final-summary-list');
    const elDrawIllustrationStrip = document.getElementById('draw-illustration-strip');

    const elDrawCountText = document.getElementById('draw-count-text');
    const elRemainingText = document.getElementById('remaining-count-text');
    const elBallCircle = document.getElementById('current-ball-circle');
    const elBallLetter = document.getElementById('current-ball-letter');
    const elBallNumber = document.getElementById('current-ball-number');
    const elBallCaption = document.getElementById('current-ball-caption');

    const btnDrawBall = document.getElementById('btn-draw-ball');
    const btnNextPrize = document.getElementById('btn-next-prize');
    const btnFinishRoom = document.getElementById('btn-finish-room');
    const btnSyncState = document.getElementById('btn-sync-state');

    const elHistoryCountBadge = document.getElementById('history-count-badge');
    const elHistoryList = document.getElementById('drawn-history-list');
    const elBingoBoard = document.getElementById('bingo-board');

    const formCheckCard = document.getElementById('check-card-form');
    const inputCheckCode = document.getElementById('check-card-code');
    const btnCheckCard = document.getElementById('btn-check-card');
    const elCheckResult = document.getElementById('check-result-box');
    const elVerificationsList = document.getElementById('verifications-list');
    const elCardCodesDetails = document.getElementById('card-codes-details');
    const elCardCodesCount = document.getElementById('card-codes-count');
    const elCardCodesList = document.getElementById('card-codes-list');

    const elAllPrizesDetails = document.getElementById('all-prizes-progress-details');
    const elAllPrizesList = document.getElementById('all-prizes-progress-list');

    // Etapa 6: Links opcionais
    const elPublicUrlInput = document.getElementById('public-url-input');
    const btnCopyPublicUrl = document.getElementById('btn-copy-public-url');
    const elRecoveryKeyInput = document.getElementById('recovery-key-input');
    const elRecoveryUrlInput = document.getElementById('recovery-url-input');
    const btnCopyKey = document.getElementById('btn-copy-key');
    const btnCopyRecoveryUrl = document.getElementById('btn-copy-recovery-url');
    const elPrivateLinksHint = document.getElementById('private-links-hint');

    function showAlert(message, type) {
        elAlert.textContent = message;
        elAlert.className = 'alert alert-' + (type || 'info');
    }

    function hideAlert() {
        elAlert.className = 'alert hidden';
        elAlert.textContent = '';
    }

    function pad2(n) {
        return n < 10 ? '0' + n : String(n);
    }

    function escapeHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function generateRequestId() {
        if (window.crypto && typeof window.crypto.randomUUID === 'function') {
            return window.crypto.randomUUID();
        }
        return 'req-' + Date.now() + '-' + Math.random().toString(36).slice(2, 12);
    }

    function savePendingDraw(requestId, expectedDrawCount, expectedPrizeOrder) {
        try {
            sessionStorage.setItem(
                PENDING_DRAW_KEY,
                JSON.stringify({
                    request_id: requestId,
                    expected_draw_count: expectedDrawCount,
                    expected_prize_order: expectedPrizeOrder,
                })
            );
        } catch (_) {}
    }

    function loadPendingDraw() {
        try {
            const raw = sessionStorage.getItem(PENDING_DRAW_KEY);
            return raw ? JSON.parse(raw) : null;
        } catch (_) {
            return null;
        }
    }

    function clearPendingDraw() {
        try { sessionStorage.removeItem(PENDING_DRAW_KEY); } catch (_) {}
    }

    function initPrivateLinksFromSession() {
        try {
            const raw = sessionStorage.getItem(ACCESS_KEY_STORAGE) || sessionStorage.getItem(LEGACY_ACCESS_KEY_STORAGE);
            if (!raw) {
                if (btnCopyKey) btnCopyKey.disabled = true;
                if (btnCopyRecoveryUrl) btnCopyRecoveryUrl.disabled = true;
                if (elPrivateLinksHint) {
                    elPrivateLinksHint.textContent = 'Por segurança, o servidor nunca armazena a chave privada em texto puro. Guarde a chave exibida no aparelho em que a sala foi criada.';
                }
                return;
            }
            const info = JSON.parse(raw);
            if (info && info.access_key) {
                elRecoveryKeyInput.value = info.access_key;
                elRecoveryUrlInput.value = info.recovery_url || '';
                btnCopyKey.disabled = false;
                btnCopyRecoveryUrl.disabled = !info.recovery_url;
            }
        } catch (_) {}
    }

    async function copyToClipboard(text, buttonEl, originalLabel) {
        if (!text) return;
        try {
            if (navigator.clipboard && navigator.clipboard.writeText) {
                await navigator.clipboard.writeText(text);
            } else {
                const ta = document.createElement('textarea');
                ta.value = text;
                ta.style.position = 'fixed';
                ta.style.opacity = '0';
                document.body.appendChild(ta);
                ta.select();
                document.execCommand('copy');
                document.body.removeChild(ta);
            }
            buttonEl.textContent = 'Copiado!';
            setTimeout(function () { buttonEl.textContent = originalLabel; }, 1800);
        } catch (_) {
            showAlert('Não foi possível copiar automaticamente. Selecione o campo e copie manualmente.', 'warning');
        }
    }

    function statusLabel(status) {
        if (status === 'running') return { text: 'Em andamento', cls: 'badge-running' };
        if (status === 'finished') return { text: 'Encerrado', cls: 'badge-finished' };
        return { text: 'Preparando', cls: 'badge-setup' };
    }

    function renderBoard(drawnBalls, currentBall) {
        const drawnSet = new Set(drawnBalls.map(function (b) { return b.ball_number; }));
        const latestNum = currentBall ? currentBall.ball_number : null;
        const rows = [
            { letter: 'B', min: 1, max: 15 },
            { letter: 'I', min: 16, max: 30 },
            { letter: 'N', min: 31, max: 45 },
            { letter: 'G', min: 46, max: 60 },
            { letter: 'O', min: 61, max: 75 },
        ];

        elBingoBoard.innerHTML = '';
        rows.forEach(function (row) {
            const rowEl = document.createElement('div');
            rowEl.className = 'board-row';

            const letterEl = document.createElement('div');
            letterEl.className = 'board-letter';
            letterEl.textContent = row.letter;
            rowEl.appendChild(letterEl);

            const cellsEl = document.createElement('div');
            cellsEl.className = 'board-cells';

            for (let n = row.min; n <= row.max; n++) {
                const cell = document.createElement('div');
                cell.className = 'board-cell';
                if (drawnSet.has(n)) cell.classList.add('drawn');
                if (latestNum === n) {
                    cell.classList.add('latest');
                    cell.setAttribute('aria-current', 'true');
                    cell.title = 'Última bola sorteada';
                }
                cell.textContent = pad2(n);
                cellsEl.appendChild(cell);
            }
            rowEl.appendChild(cellsEl);
            elBingoBoard.appendChild(rowEl);
        });
    }

    function renderHistory(drawnBalls) {
        elHistoryCountBadge.textContent = String((drawnBalls || []).length);
        elHistoryList.innerHTML = '';
        if (!drawnBalls || drawnBalls.length === 0) {
            const li = document.createElement('li');
            li.className = 'muted empty-hint';
            li.textContent = 'Nenhuma bola sorteada ainda neste prêmio.';
            elHistoryList.appendChild(li);
            return;
        }

        const lastIdx = drawnBalls.length - 1;
        drawnBalls.forEach(function (ball, idx) {
            const isLatest = idx === lastIdx;
            const li = document.createElement('li');
            li.className = 'history-pill' + (isLatest ? ' is-latest' : '');
            if (isLatest) li.setAttribute('aria-current', 'true');

            const seq = document.createElement('span');
            seq.className = 'seq';
            seq.textContent = ball.draw_order + 'ª';

            const label = document.createElement('span');
            label.textContent = ball.ball_label;

            li.appendChild(seq);
            li.appendChild(label);

            if (isLatest) {
                const tag = document.createElement('span');
                tag.className = 'latest-tag';
                tag.textContent = '★ ÚLTIMA';
                li.appendChild(tag);
            }
            elHistoryList.appendChild(li);
        });
        elHistoryList.scrollTop = elHistoryList.scrollHeight;
    }

    function renderVerifications(verifications) {
        elVerificationsList.innerHTML = '';
        if (!verifications || verifications.length === 0) {
            const p = document.createElement('p');
            p.className = 'muted empty-hint';
            p.textContent = 'Nenhuma cartela vencedora conferida neste prêmio.';
            elVerificationsList.appendChild(p);
            return;
        }

        verifications.forEach(function (v) {
            const item = document.createElement('div');
            item.className = 'verif-item' + (v.is_tie ? ' is-tie' : '');

            const top = document.createElement('div');
            top.className = 'verif-top';

            const strong = document.createElement('strong');
            strong.textContent = 'Cartela ' + v.card_code;

            const isFullCardWin = (v.winning_lines || []).some(function (l) { return l.type === 'full_card'; });
            const tag = document.createElement('span');
            tag.className = 'verif-tag';
            tag.textContent = v.is_tie ? 'EMPATE' : (isFullCardWin ? 'CARTELA CHEIA' : 'QUINA VÁLIDA');

            top.appendChild(strong);
            top.appendChild(tag);

            const lineLabels = (v.winning_lines || []).map(function (l) { return l.label; }).join(', ');
            const details = document.createElement('div');
            details.className = 'small-text';
            details.textContent =
                'Completou na ' + v.winning_draw_order + 'ª bola (' + v.winning_ball_label + ') • ' + lineLabels;

            item.appendChild(top);
            item.appendChild(details);
            elVerificationsList.appendChild(item);
        });
    }

    function renderPrizesSummaryList(container, prizes, currentPrizeOrder) {
        container.innerHTML = '';
        (prizes || []).forEach(function (p) {
            const box = document.createElement('div');
            const isCurrent = p.prize_order === currentPrizeOrder && p.status !== 'finished';
            box.className = 'prize-summary-row' + (isCurrent ? ' is-active' : (p.status === 'finished' ? ' is-done' : ''));

            const winnersText = (p.winners && p.winners.length > 0)
                ? p.winners.map(function (w) {
                    return w.card_code + (w.is_tie ? ' (Empate)' : '') + ' na ' + w.winning_draw_order + 'ª bola (' + w.winning_ball_label + ')';
                }).join('; ')
                : 'Nenhum ganhador registrado';

            const statusBadgeText = p.status === 'finished' ? 'Concluído' : (isCurrent ? 'Em andamento' : 'Aguardando');
            box.innerHTML =
                '<div class="verif-top">' +
                '<strong>' + p.prize_order + 'º prêmio: ' + escapeHtml(p.description) + '</strong>' +
                '<span class="badge ' + (p.status === 'finished' ? 'badge-finished' : (isCurrent ? 'badge-running' : 'badge-setup')) + '">' + statusBadgeText + '</span>' +
                '</div>' +
                '<div class="small-text muted">' + escapeHtml(p.mode_summary) + ' • ' + p.draw_count + ' bola(s) sorteada(s)</div>' +
                '<div class="small-text"><strong>Ganhador(es):</strong> ' + escapeHtml(winnersText) + '</div>';

            container.appendChild(box);
        });
    }

    function renderState(state) {
        const previousBallNum = currentState && currentState.current_ball ? currentState.current_ball.ball_number : null;
        const previousPrizeOrder = currentState ? currentState.current_prize_order : null;
        currentState = state;

        if (previousPrizeOrder !== null && previousPrizeOrder !== state.current_prize_order) {
            elCheckResult.classList.add('hidden');
            inputCheckCode.value = '';
        }

        // Cabeçalho
        elRoomTitle.textContent = state.title;
        document.title = state.title + ' • Bingando — Diversão em família';

        const st = statusLabel(state.status);
        elStatusBadge.textContent = st.text;
        elStatusBadge.className = 'badge ' + st.cls;

        const curOrder = state.current_prize_order || 1;
        const totPrizes = state.total_prizes || 1;
        elModeBadge.textContent = state.game_mode
            ? ('Prêmio ' + curOrder + ' de ' + totPrizes + ' • ' + state.game_mode_label)
            : 'Regra pendente';
        elModeBadge.className = 'badge ' + (state.game_mode ? 'badge-mode-confirmed' : 'badge-mode-pending');

        // Fallback para salas legadas sem modalidade
        const modeMissing = !state.game_mode;
        if (elLegacyModeCard) {
            elLegacyModeCard.classList.toggle('hidden', !modeMissing);
        }

        // Decide qual etapa exibir: Etapa 4 (Cartelas) vs Etapa 5 (Sorteio)
        const gameStarted = state.status !== 'setup' || (state.total_drawn_all_prizes || 0) > 0;
        const showCardsStep = !modeMissing && !gameStarted && (preferredStep === 'cards' || state.cards_count === 0);

        elStepCards.classList.toggle('hidden', !showCardsStep || modeMissing);
        elStepDraw.classList.toggle('hidden', showCardsStep || modeMissing);

        // Etapa 4: Cartelas
        if (elCardsPrizesInfo) {
            elCardsPrizesInfo.textContent = totPrizes === 1
                ? ('1 prêmio configurado (' + state.mode_summary + ').')
                : (totPrizes + ' prêmios configurados — as mesmas cartelas valem para todos eles.');
        }

        const cardsLocked = Boolean(state.cards_locked);
        if (state.cards_count > 0) {
            const pages = Math.ceil(state.cards_count / 4);
            elCardsStatusSummary.classList.remove('hidden');
            elCardsStatusSummary.innerHTML =
                '<strong>' + state.cards_count + ' cartela(s) gerada(s)</strong> (' + pages + ' folha' + (pages > 1 ? 's' : '') + ' A4 em grade 2 × 2). ' +
                'Você pode baixar e reimprimir o PDF quantas vezes precisar mantendo os mesmos números e códigos.';
            btnDownloadPdf.href = pdfUrl;
            btnDownloadPdf.classList.remove('hidden');
            btnGoToDraw.classList.remove('hidden');
            btnGenerateCards.textContent = 'Substituir cartelas';
            inputCardsQuantity.value = String(state.cards_count);

            btnReprintPdfTop.href = pdfUrl;
            btnReprintPdfTop.classList.remove('hidden');

            elCardCodesDetails.classList.remove('hidden');
            elCardCodesCount.textContent = String((state.card_codes || []).length);
            elCardCodesList.innerHTML = '';
            (state.card_codes || []).forEach(function (c) {
                const chip = document.createElement('button');
                chip.type = 'button';
                chip.className = 'code-chip';
                chip.textContent = c.card_code;
                chip.title = 'Clique para preencher na conferência';
                chip.addEventListener('click', function () {
                    inputCheckCode.value = c.card_code;
                    inputCheckCode.focus();
                });
                elCardCodesList.appendChild(chip);
            });
        } else {
            elCardsStatusSummary.classList.add('hidden');
            btnDownloadPdf.classList.add('hidden');
            btnGoToDraw.classList.add('hidden');
            btnReprintPdfTop.classList.add('hidden');
            btnGenerateCards.textContent = 'Gerar cartelas';
            elCardCodesDetails.classList.add('hidden');
        }
        inputCardsQuantity.disabled = cardsLocked;
        btnGenerateCards.disabled = cardsLocked;
        btnEditCardsBeforeStart.classList.toggle('hidden', cardsLocked);

        // Etapa 5: Banner do Prêmio Atual
        const curPrize = state.current_prize;
        elPrizeProgress.textContent = 'Prêmio ' + curOrder + ' de ' + totPrizes;
        elPrizeDesc.textContent = curPrize ? curPrize.description : ('Prêmio ' + curOrder);
        elPrizeRuleDetail.textContent = 'Regra deste prêmio: ' + (curPrize ? curPrize.mode_summary : state.mode_summary);

        // Resumo final quando encerrado
        const finished = state.status === 'finished';
        elFinalSummaryCard.classList.toggle('hidden', !finished);
        if (elDrawIllustrationStrip) {
            elDrawIllustrationStrip.classList.toggle('hidden', finished);
        }
        if (finished) {
            renderPrizesSummaryList(elFinalSummaryList, state.prizes || [], curOrder);
        }

        // Lista recolhida de progresso quando há mais de 1 prêmio
        if (totPrizes > 1 && !finished) {
            elAllPrizesDetails.classList.remove('hidden');
            renderPrizesSummaryList(elAllPrizesList, state.prizes || [], curOrder);
        } else {
            elAllPrizesDetails.classList.add('hidden');
        }

        // Bola atual
        elDrawCountText.textContent = state.draw_count + ' de 75 bolas';
        elRemainingText.textContent = '(' + state.remaining_balls + ' restantes)';

        const allDrawn = state.draw_count >= 75;
        const cardsPending = Boolean(state.cards_required_to_start);

        if (state.current_ball) {
            const cb = state.current_ball;
            elBallCircle.className = 'ball-hero ball-active';
            elBallLetter.textContent = cb.letter;
            elBallNumber.textContent = pad2(cb.ball_number);
            elBallCaption.textContent = cb.draw_order + 'ª bola deste prêmio: ' + cb.ball_label;

            if (previousBallNum !== cb.ball_number) {
                elBallCircle.classList.add('ball-pop');
                setTimeout(function () { elBallCircle.classList.remove('ball-pop'); }, 220);
            }
        } else {
            elBallCircle.className = 'ball-hero ball-empty';
            elBallLetter.textContent = '—';
            elBallNumber.textContent = 'Pronto';
            if (cardsPending) {
                elBallCaption.textContent = 'Gere pelo menos uma cartela antes de sortear.';
            } else if (curOrder > 1 && !finished) {
                elBallCaption.textContent = 'Quadro limpo para o ' + curOrder + 'º prêmio! Avise todos para limparem as marcações e sorteie a 1ª bola.';
            } else {
                elBallCaption.textContent = 'Tudo pronto! Toque no botão abaixo para sortear a primeira bola.';
            }
        }

        btnDrawBall.disabled = isDrawing || finished || allDrawn || modeMissing || cardsPending;
        if (finished) {
            btnDrawBall.textContent = 'Bingo encerrado';
        } else if (allDrawn) {
            btnDrawBall.textContent = 'Todas as 75 bolas sorteadas neste prêmio';
        } else if (cardsPending) {
            btnDrawBall.textContent = 'Gere pelo menos uma cartela antes de sortear';
        } else if (!isDrawing) {
            btnDrawBall.textContent = 'Sortear próxima bola';
        }

        // Botão próximo prêmio vs encerrar bingo
        const hasNext = Boolean(state.has_next_prize);
        btnNextPrize.classList.toggle('hidden', !hasNext || finished);
        btnNextPrize.disabled = isAdvancingPrize || finished || !hasNext;
        btnFinishRoom.disabled = finished;
        btnFinishRoom.textContent = finished
            ? 'Bingo encerrado'
            : (hasNext ? 'Encerrar bingo agora' : 'Encerrar bingo (último prêmio)');

        renderHistory(state.drawn_balls || []);
        renderBoard(state.drawn_balls || [], state.current_ball);
        renderVerifications(state.verifications || []);
    }

    async function fetchRoomState(checkRequestId) {
        let url = 'api.php?action=room_state&sala=' + encodeURIComponent(publicCode);
        if (checkRequestId) {
            url += '&check_request_id=' + encodeURIComponent(checkRequestId);
        }
        const resp = await fetch(url, { cache: 'no-store' });
        const data = await resp.json();
        if (!resp.ok || !data.ok) {
            throw new Error(data.error || 'Erro ao consultar o estado da sala no servidor.');
        }
        if (data.csrf_token) csrfToken = data.csrf_token;
        return data;
    }

    async function syncFromServer(showFeedback) {
        const pending = loadPendingDraw();
        try {
            const data = await fetchRoomState(pending ? pending.request_id : null);
            renderState(data.state);

            if (pending && data.state.request_check) {
                clearPendingDraw();
                if (data.state.request_check.found) {
                    const b = data.state.request_check.ball;
                    showAlert(
                        'Conexão recuperada: a ' + b.draw_order + 'ª bola (' + b.ball_label + ') já estava gravada no servidor e foi restaurada.',
                        'success'
                    );
                    return;
                }
                showAlert('Estado sincronizado. O sorteio anterior não chegou a ser gravado — você pode tentar novamente.', 'warning');
                return;
            }
            if (showFeedback) {
                showAlert('Estado sincronizado com o servidor.', 'success');
            }
        } catch (err) {
            showAlert(err.message || 'Não foi possível conectar ao servidor.', 'error');
        }
    }

    async function handleDrawBall() {
        if (isDrawing || !currentState) return;
        if (currentState.status === 'finished' || currentState.draw_count >= 75) return;
        if (currentState.cards_required_to_start) {
            showAlert('Gere pelo menos uma cartela antes de sortear.', 'warning');
            return;
        }

        hideAlert();
        const existingPending = loadPendingDraw();
        if (existingPending && existingPending.request_id) {
            showAlert('Consultando o estado salvo antes de sortear novamente...', 'warning');
            await syncFromServer(false);
            return;
        }

        const requestId = generateRequestId();
        const expectedDrawCount = currentState.draw_count;
        const expectedPrizeOrder = currentState.current_prize_order;

        isDrawing = true;
        btnDrawBall.disabled = true;
        btnDrawBall.textContent = 'Sorteando...';
        savePendingDraw(requestId, expectedDrawCount, expectedPrizeOrder);

        try {
            const resp = await fetch('api.php?action=draw_ball', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': csrfToken,
                },
                body: JSON.stringify({
                    public_code: publicCode,
                    expected_draw_count: expectedDrawCount,
                    expected_prize_order: expectedPrizeOrder,
                    request_id: requestId,
                }),
            });

            const data = await resp.json();
            clearPendingDraw();

            if (!resp.ok || !data.ok) {
                if (data.state) renderState(data.state);
                showAlert(data.error || 'Não foi possível sortear a bola.', data.code === 'STALE_STATE' ? 'warning' : 'error');
                return;
            }

            preferredStep = 'draw';
            renderState(data.state);
        } catch (_) {
            showAlert('A resposta não chegou. Consultando estado salvo no servidor...', 'warning');
            try {
                const recovered = await fetchRoomState(requestId);
                clearPendingDraw();
                renderState(recovered.state);
                if (recovered.state.request_check && recovered.state.request_check.found) {
                    const b = recovered.state.request_check.ball;
                    showAlert('Bola ' + b.ball_label + ' já estava salva no servidor e foi restaurada sem duplicar.', 'success');
                } else {
                    showAlert('O sorteio anterior não foi gravado. Tela sincronizada — tente novamente.', 'warning');
                }
            } catch (_) {
                showAlert('Sem conexão. Clique em "Sincronizar" ou recarregue quando a internet voltar.', 'error');
            }
        } finally {
            isDrawing = false;
            if (currentState) renderState(currentState);
        }
    }

    function renderCheckResult(data) {
        const card = data.card;
        const ev = data.evaluation;
        const isTie = Boolean(data.is_tie);
        const tiedCards = data.tied_cards || [];
        const isFullCard = ev.game_mode === 'full_card';

        elCheckResult.classList.remove('hidden', 'result-winner', 'result-tie', 'result-none');
        let statusClass = 'result-none';
        let titleText = isFullCard
            ? ('Cartela ' + card.card_code + ' — Ainda não completou a Cartela cheia')
            : ('Cartela ' + card.card_code + ' — Ainda não completou quina válida');
        let detailHtml = '';

        if (ev.is_winner && isTie) {
            statusClass = 'result-tie';
            titleText = 'EMPATE REGISTRADO — Cartela ' + card.card_code;
            detailHtml += '<p><strong>Empate na ' + ev.winning_draw_order + 'ª bola (' + ev.winning_ball_label + ')!</strong> Cartelas empatadas: <strong>' + tiedCards.join(', ') + '</strong>.</p>';
        } else if (ev.is_winner) {
            statusClass = 'result-winner';
            titleText = (isFullCard ? 'CARTELA CHEIA VÁLIDA!' : 'QUINA VÁLIDA!') + ' — Cartela ' + card.card_code;
            detailHtml += '<p>Completou na <strong>' + ev.winning_draw_order + 'ª bola (' + ev.winning_ball_label + ')</strong>. A rodada continua aberta até você avançar ou encerrar.</p>';
        } else if (isFullCard) {
            detailHtml += '<p>Ainda faltam <strong>' + ev.missing_numbers_count + ' de ' + ev.total_numbers_count + '</strong> números para completar a Cartela cheia.</p>';
        } else {
            detailHtml += '<p>Esta cartela ainda não completou nenhuma quina válida neste prêmio.</p>';
        }

        if (ev.valid_winning_lines && ev.valid_winning_lines.length > 0) {
            detailHtml += '<ul class="check-lines-list">';
            ev.valid_winning_lines.forEach(function (line) {
                detailHtml += '<li><strong>' + escapeHtml(line.label) + '</strong> — fechou na ' + line.completed_at_order + 'ª bola (' + escapeHtml(line.completed_ball_label) + ')</li>';
            });
            detailHtml += '</ul>';
        }

        if (!ev.is_winner && ev.inactive_completed_lines && ev.inactive_completed_lines.length > 0) {
            const labels = ev.inactive_completed_lines.map(function (l) { return l.label; }).join(', ');
            detailHtml += isFullCard
                ? '<p class="small-text"><strong>Observação:</strong> completou ' + escapeHtml(labels) + ', mas neste prêmio vale apenas Cartela cheia.</p>'
                : '<p class="small-text"><strong>Observação:</strong> completou ' + escapeHtml(labels) + ', mas essa direção não está ativa neste prêmio.</p>';
        }

        let gridHtml = '<div class="mini-card-grid">';
        ['B', 'I', 'N', 'G', 'O'].forEach(function (ltr) {
            gridHtml += '<div class="mini-head">' + ltr + '</div>';
        });
        for (let r = 0; r < 5; r++) {
            for (let c = 0; c < 5; c++) {
                const val = card.grid[r][c];
                const marked = ev.marked_cells[r][c];
                const winning = ev.winning_cells[r][c];
                const isFree = r === 2 && c === 2 && val === null;
                let cls = 'mini-cell';
                if (isFree) cls += ' is-free';
                if (marked) cls += ' is-marked';
                if (winning) cls += ' is-win';
                if (isFree && logoUrl) {
                    gridHtml += '<div class="' + cls + '"><img src="' + escapeHtml(logoUrl) + '" alt="Livre" class="mini-free-logo"><span>LIVRE</span></div>';
                } else {
                    gridHtml += '<div class="' + cls + '">' + (isFree ? 'LIVRE' : pad2(val)) + '</div>';
                }
            }
        }
        gridHtml += '</div>';

        elCheckResult.classList.add(statusClass);
        elCheckResult.innerHTML = '<h3 class="check-result-title">' + escapeHtml(titleText) + '</h3>' + detailHtml + gridHtml;
    }

    // Listeners
    if (btnCopyPublicUrl) btnCopyPublicUrl.addEventListener('click', function () { copyToClipboard(elPublicUrlInput.value, btnCopyPublicUrl, 'Copiar link'); });
    if (btnCopyKey) btnCopyKey.addEventListener('click', function () { copyToClipboard(elRecoveryKeyInput.value, btnCopyKey, 'Copiar chave'); });
    if (btnCopyRecoveryUrl) btnCopyRecoveryUrl.addEventListener('click', function () { copyToClipboard(elRecoveryUrlInput.value, btnCopyRecoveryUrl, 'Copiar link privado'); });

    btnGoToDraw.addEventListener('click', function () {
        if (!currentState || currentState.cards_count < 1) {
            showAlert('Gere pelo menos uma cartela antes de ir para o sorteio.', 'warning');
            return;
        }
        preferredStep = 'draw';
        renderState(currentState);
        try { window.scrollTo({ top: 0, behavior: 'smooth' }); } catch (_) {}
    });

    btnEditCardsBeforeStart.addEventListener('click', function () {
        if (!currentState || currentState.cards_locked) return;
        preferredStep = 'cards';
        renderState(currentState);
    });

    btnDrawBall.addEventListener('click', handleDrawBall);
    btnSyncState.addEventListener('click', function () { syncFromServer(true); });

    btnNextPrize.addEventListener('click', async function () {
        if (isAdvancingPrize || !currentState || !currentState.has_next_prize) return;
        const nextNum = currentState.current_prize_order + 1;
        const nextPrizeObj = (currentState.prizes || []).find(function (p) { return p.prize_order === nextNum; });
        const nextDesc = nextPrizeObj ? ('"' + nextPrizeObj.description + '"') : (nextNum + 'º prêmio');

        const confirmed = window.confirm(
            'Ir para o Prêmio ' + nextNum + ' de ' + currentState.total_prizes + ' (' + nextDesc + ')?\n\n' +
            'Avise todos os participantes para limparem as marcações — eles podem continuar usando as mesmas cartelas!\n' +
            'O histórico e os ganhadores dos prêmios anteriores continuarão salvos.'
        );
        if (!confirmed) return;

        isAdvancingPrize = true;
        btnNextPrize.disabled = true;
        try {
            const resp = await fetch('api.php?action=next_prize', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': csrfToken,
                },
                body: JSON.stringify({
                    public_code: publicCode,
                    expected_prize_order: currentState.current_prize_order,
                }),
            });
            const data = await resp.json();
            if (!resp.ok || !data.ok) {
                if (data.state) renderState(data.state);
                showAlert(data.error || 'Não foi possível avançar para o próximo prêmio.', 'error');
                return;
            }
            renderState(data.state);
            showAlert(
                'Agora valendo o Prêmio ' + data.state.current_prize_order + ' de ' + data.state.total_prizes +
                '! Avise todos para limparem as marcações usando as mesmas cartelas.',
                'success'
            );
        } catch (_) {
            showAlert('Erro de conexão ao avançar de prêmio.', 'error');
        } finally {
            isAdvancingPrize = false;
            if (currentState) renderState(currentState);
        }
    });

    btnFinishRoom.addEventListener('click', async function () {
        if (!currentState || currentState.status === 'finished') return;
        const msg = currentState.has_next_prize
            ? 'Ainda existem prêmios não sorteados. Tem certeza que deseja encerrar o bingo agora?'
            : 'Este é o último prêmio. Deseja encerrar o bingo e ver o resumo final de todos os prêmios?';
        if (!window.confirm(msg)) return;

        btnFinishRoom.disabled = true;
        try {
            const resp = await fetch('api.php?action=finish_room', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': csrfToken,
                },
                body: JSON.stringify({ public_code: publicCode }),
            });
            const data = await resp.json();
            if (!resp.ok || !data.ok) {
                showAlert(data.error || 'Erro ao encerrar o bingo.', 'error');
                btnFinishRoom.disabled = false;
                return;
            }
            preferredStep = 'draw';
            renderState(data.state);
            showAlert('Bingo encerrado! Confira o resumo de todos os prêmios acima.', 'info');
        } catch (_) {
            showAlert('Erro de conexão ao encerrar o bingo.', 'error');
            btnFinishRoom.disabled = false;
        }
    });

    formGenerateCards.addEventListener('submit', async function (ev) {
        ev.preventDefault();
        hideAlert();
        if (!currentState || currentState.cards_locked) return;

        const qty = parseInt(inputCardsQuantity.value, 10);
        if (isNaN(qty) || qty < 1 || qty > 200) {
            showAlert('Informe entre 1 e 200 cartelas.', 'warning');
            return;
        }

        let replaceExisting = false;
        if (currentState.cards_count > 0) {
            const ok = window.confirm(
                'Atenção: já existem ' + currentState.cards_count + ' cartelas geradas.\n' +
                'Se você substituir agora, os números e códigos impressos anteriormente deixarão de valer.\n\nDeseja realmente gerar novas cartelas?'
            );
            if (!ok) return;
            replaceExisting = true;
        }

        btnGenerateCards.disabled = true;
        btnGenerateCards.textContent = 'Gerando cartelas...';
        try {
            const resp = await fetch('api.php?action=generate_cards', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': csrfToken,
                },
                body: JSON.stringify({
                    public_code: publicCode,
                    quantity: qty,
                    replace_existing: replaceExisting,
                }),
            });
            const data = await resp.json();
            if (!resp.ok || !data.ok) {
                if (data.state) renderState(data.state);
                showAlert(data.error || 'Erro ao gerar cartelas.', 'error');
                return;
            }
            renderState(data.state);
            showAlert(qty + ' cartela(s) pronta(s)! Baixe o PDF e clique em "Ir para o sorteio".', 'success');
        } catch (_) {
            showAlert('Falha de conexão ao gerar cartelas.', 'error');
        } finally {
            if (currentState) renderState(currentState);
        }
    });

    formCheckCard.addEventListener('submit', async function (ev) {
        ev.preventDefault();
        hideAlert();
        const code = inputCheckCode.value.trim();
        if (!code) return;

        btnCheckCard.disabled = true;
        btnCheckCard.textContent = 'Conferindo...';
        try {
            const resp = await fetch('api.php?action=check_card', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': csrfToken,
                },
                body: JSON.stringify({
                    public_code: publicCode,
                    card_code: code,
                }),
            });
            const data = await resp.json();
            if (!resp.ok || !data.ok) {
                elCheckResult.classList.add('hidden');
                showAlert(data.error || 'Não foi possível conferir esta cartela.', 'error');
                return;
            }
            renderState(data.state);
            renderCheckResult(data);
        } catch (_) {
            showAlert('Falha de conexão ao conferir a cartela.', 'error');
        } finally {
            btnCheckCard.disabled = false;
            btnCheckCard.textContent = 'Conferir';
        }
    });

    if (formLegacyRules) {
        formLegacyRules.addEventListener('submit', async function (ev) {
            ev.preventDefault();
            const rQ = document.getElementById('legacy-mode-quina');
            const rF = document.getElementById('legacy-mode-full');
            const mode = rQ && rQ.checked ? 'quina' : (rF && rF.checked ? 'full_card' : null);
            if (!mode) {
                showAlert('Escolha Quina ou Cartela cheia.', 'warning');
                return;
            }
            try {
                const resp = await fetch('api.php?action=update_rules', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken },
                    body: JSON.stringify({
                        public_code: publicCode,
                        game_mode: mode,
                        rules: { horizontal: true, vertical: true, diagonal: true },
                    }),
                });
                const data = await resp.json();
                if (resp.ok && data.ok) renderState(data.state);
                else showAlert(data.error || 'Erro ao confirmar regra.', 'error');
            } catch (_) {
                showAlert('Falha de conexão.', 'error');
            }
        });
    }

    function updateOfflineHints() {
        const isOffline = (typeof navigator !== 'undefined' && navigator.onLine === false);
        document.querySelectorAll('.offline-links-hint').forEach(function (el) {
            el.classList.toggle('hidden', !isOffline);
        });
    }
    window.addEventListener('online', updateOfflineHints);
    window.addEventListener('offline', updateOfflineHints);
    updateOfflineHints();

    initPrivateLinksFromSession();
    syncFromServer(false);
})();
