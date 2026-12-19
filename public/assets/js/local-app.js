'use strict';

(function () {
    const DB = window.BingandoLocalDB;
    const Rules = window.BingandoLocalRules;
    const Pdf = window.BingandoLocalPdf;
    if (!DB || !Rules || !Pdf) return;

    const logoUrl = document.body.dataset.logoUrl || 'img/logo_gambare.png';
    const urlParams = new URLSearchParams(window.location.search);
    let preferredStep = urlParams.get('etapa') === 'cartelas' ? 'cards' : 'auto';

    let currentRound = null;
    let isDrawing = false;
    let isAdvancingPrize = false;

    const elAlert = document.getElementById('local-alert');
    const elRoomTitle = document.getElementById('local-room-title');
    const elStatusBadge = document.getElementById('local-status-badge');
    const elModeBadge = document.getElementById('local-mode-badge');

    const elUnconfigured = document.getElementById('local-unconfigured-card');
    const elStepCards = document.getElementById('step-local-cards');
    const elStepDraw = document.getElementById('step-local-draw');

    // Etapa 4: Cartelas
    const elCardsPrizesInfo = document.getElementById('local-cards-prizes-info');
    const elCardsLockBadge = document.getElementById('local-cards-lock-badge');
    const elCardsSummary = document.getElementById('local-cards-summary');
    const formGenCards = document.getElementById('local-generate-cards-form');
    const inputCardsQty = document.getElementById('local-cards-quantity');
    const btnGenCards = document.getElementById('btn-local-generate-cards');
    const btnDownloadPdf = document.getElementById('btn-local-download-pdf');
    const btnGoToDraw = document.getElementById('btn-local-go-to-draw');

    // Etapa 5: Sorteio
    const elPrizeProgress = document.getElementById('local-prize-progress');
    const elPrizeDesc = document.getElementById('local-prize-description');
    const elPrizeRuleDetail = document.getElementById('local-prize-rule-detail');
    const btnReprintPdfTop = document.getElementById('btn-local-reprint-pdf-top');
    const btnEditCards = document.getElementById('btn-local-edit-cards');

    const elFinalSummary = document.getElementById('local-final-summary');
    const elFinalSummaryList = document.getElementById('local-final-summary-list');
    const elDrawIllustrationStrip = document.getElementById('local-draw-illustration-strip');

    const elDrawCount = document.getElementById('local-draw-count');
    const elRemainingCount = document.getElementById('local-remaining-count');
    const elBallCircle = document.getElementById('local-ball-circle');
    const elBallLetter = document.getElementById('local-ball-letter');
    const elBallNumber = document.getElementById('local-ball-number');
    const elBallCaption = document.getElementById('local-ball-caption');

    const btnDraw = document.getElementById('btn-local-draw');
    const btnNextPrize = document.getElementById('btn-local-next-prize');
    const btnFinish = document.getElementById('btn-local-finish');

    const elHistoryCount = document.getElementById('local-history-count');
    const elHistoryList = document.getElementById('local-history-list');
    const elBoard = document.getElementById('local-bingo-board');

    const formCheck = document.getElementById('local-check-form');
    const inputCheckCode = document.getElementById('local-check-code');
    const elCheckResult = document.getElementById('local-check-result');
    const elVerificationsList = document.getElementById('local-verifications-list');
    const elCodesDetails = document.getElementById('local-codes-details');
    const elCodesCount = document.getElementById('local-codes-count');
    const elCodesList = document.getElementById('local-codes-list');

    const elAllPrizesDetails = document.getElementById('local-all-prizes-details');
    const elAllPrizesList = document.getElementById('local-all-prizes-list');

    // Etapa 6: Backup offline
    const btnExport = document.getElementById('btn-local-export');
    const inputImport = document.getElementById('input-local-import');

    function showAlert(msg, type) {
        elAlert.textContent = msg;
        elAlert.className = 'alert alert-' + (type || 'info');
    }

    function hideAlert() {
        elAlert.className = 'alert hidden';
        elAlert.textContent = '';
    }

    function escapeHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function statusInfo(status) {
        if (status === 'running') return { text: 'Em andamento', cls: 'badge-running' };
        if (status === 'finished') return { text: 'Encerrado', cls: 'badge-finished' };
        return { text: 'Preparando', cls: 'badge-setup' };
    }

    function renderBoard(drawnBalls, currentBall) {
        const drawnSet = new Set((drawnBalls || []).map(function (b) { return b.ball_number; }));
        const latestNum = currentBall ? currentBall.ball_number : null;

        elBoard.innerHTML = '';
        Rules.COLUMNS.forEach(function (row) {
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
                cell.textContent = Rules.pad2(n);
                cellsEl.appendChild(cell);
            }

            rowEl.appendChild(cellsEl);
            elBoard.appendChild(rowEl);
        });
    }

    function renderHistory(drawnBalls) {
        const list = drawnBalls || [];
        elHistoryCount.textContent = String(list.length);
        elHistoryList.innerHTML = '';
        if (list.length === 0) {
            const li = document.createElement('li');
            li.className = 'muted empty-hint';
            li.textContent = 'Nenhuma bola sorteada ainda neste prêmio.';
            elHistoryList.appendChild(li);
            return;
        }

        const lastIdx = list.length - 1;
        list.forEach(function (ball, idx) {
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

    function buildPrizesSummaryHtml(prizes, currentOrder, isFinished) {
        return (prizes || []).map(function (p) {
            const isCurrent = !isFinished && p.prize_order === currentOrder;
            const statusText = p.status === 'finished'
                ? 'Concluído'
                : (isCurrent ? 'Em jogo agora' : 'Aguardando');
            const badgeCls = p.status === 'finished'
                ? 'badge-finished'
                : (isCurrent ? 'badge-running' : 'badge-setup');

            const winners = p.verifications || [];
            let winnersHtml = '<span class="muted small-text">Nenhum ganhador conferido</span>';
            if (winners.length > 0) {
                winnersHtml = winners.map(function (w) {
                    return '<strong>' + escapeHtml(w.card_code) + '</strong>' +
                        (w.is_tie ? ' (empate na ' : ' (') + w.winning_draw_order + 'ª bola • ' + escapeHtml(w.winning_ball_label) + ')';
                }).join(', ');
            }

            const drawCount = (p.drawn_balls || []).length;
            const ruleDesc = Rules.describeMode(p.game_mode, p.rules);

            return (
                '<div class="prize-summary-row' + (isCurrent ? ' is-current' : '') + '">' +
                    '<div class="prize-summary-top">' +
                        '<strong>' + p.prize_order + 'º prêmio: ' + escapeHtml(p.description) + '</strong>' +
                        '<span class="badge ' + badgeCls + '">' + statusText + '</span>' +
                    '</div>' +
                    '<div class="small-text muted">' +
                        'Regra: ' + escapeHtml(ruleDesc) + ' • ' + drawCount + ' bola(s) sorteada(s)' +
                    '</div>' +
                    '<div class="small-text">Ganhadores: ' + winnersHtml + '</div>' +
                '</div>'
            );
        }).join('');
    }

    function renderRound(rawRound) {
        const round = Rules.normalizeRound(rawRound);
        const prevBall = currentRound && currentRound.drawn_balls.length > 0
            ? currentRound.drawn_balls[currentRound.drawn_balls.length - 1].ball_number
            : null;
        const prevPrizeOrder = currentRound ? currentRound.current_prize_order : null;
        currentRound = round;

        const prizes = round.prizes || [];
        const totalPrizes = Math.max(1, prizes.length);
        const activePrize = Rules.getActivePrize(round);
        const currentOrder = activePrize ? activePrize.prize_order : 1;
        const drawnBalls = round.drawn_balls || [];
        const drawCount = drawnBalls.length;
        const remaining = Rules.MAX_BALLS - drawCount;
        const currentBall = drawCount > 0 ? drawnBalls[drawCount - 1] : null;
        const cardsCount = (round.cards || []).length;
        const totalBallsAll = Rules.totalBallsDrawnAllPrizes(round);
        const cardsLocked = (round.status !== 'setup') || (totalBallsAll > 0);
        const finished = round.status === 'finished';
        const allDrawn = drawCount >= Rules.MAX_BALLS;
        const hasNextPrize = !finished && currentOrder < totalPrizes;
        const isLastPrize = currentOrder >= totalPrizes;
        const isConfigured = activePrize && Rules.isValidMode(activePrize.game_mode);

        // Cabeçalho
        elRoomTitle.textContent = round.title;
        document.title = round.title + ' • Bingando (Sem internet)';

        const st = statusInfo(round.status);
        elStatusBadge.textContent = st.text;
        elStatusBadge.className = 'badge ' + st.cls;

        if (isConfigured) {
            elModeBadge.textContent = 'Prêmio ' + currentOrder + ' de ' + totalPrizes + ' • ' + Rules.modeLabel(activePrize.game_mode);
            elModeBadge.className = 'badge badge-mode-confirmed';
        } else {
            elModeBadge.textContent = 'Aguardando configuração';
            elModeBadge.className = 'badge badge-mode-pending';
        }

        if (!isConfigured) {
            elUnconfigured.classList.remove('hidden');
            elStepCards.classList.add('hidden');
            elStepDraw.classList.add('hidden');
            return;
        }
        elUnconfigured.classList.add('hidden');

        // Decide etapa (Cartelas vs Sorteio)
        const mustBeInCards = !cardsLocked && cardsCount < 1;
        const showCardsStep = mustBeInCards || (preferredStep === 'cards' && !cardsLocked);

        elStepCards.classList.toggle('hidden', !showCardsStep);
        elStepDraw.classList.toggle('hidden', showCardsStep);

        // Atualiza Etapa 4: Cartelas
        elCardsPrizesInfo.textContent =
            round.title + ' • ' + totalPrizes + (totalPrizes > 1 ? ' prêmios configurados.' : ' prêmio configurado.');
        elCardsLockBadge.textContent = cardsLocked ? 'Travado após a 1ª bola' : 'Passo 3 de 3';
        elCardsLockBadge.className = 'badge ' + (cardsLocked ? 'badge-locked' : 'badge-setup');

        if (cardsCount > 0) {
            const pages = Math.ceil(cardsCount / 4);
            elCardsSummary.classList.remove('hidden');
            elCardsSummary.innerHTML =
                '<strong>' + cardsCount + ' cartela(s) única(s) salva(s) neste aparelho</strong> (' +
                pages + ' folha' + (pages > 1 ? 's' : '') + ' A4 em grade 2 × 2). ' +
                'Baixe o PDF para imprimir ou reimprimir preservando os mesmos números e códigos.';
            btnDownloadPdf.classList.remove('hidden');
            btnDownloadPdf.textContent = 'Baixar PDF (' + cardsCount + ' cartelas)';
            btnGoToDraw.classList.remove('hidden');
            btnGenCards.textContent = 'Gerar novas cartelas';
            btnGenCards.className = 'btn btn-outline btn-lg';
            inputCardsQty.value = String(cardsCount);
        } else {
            elCardsSummary.classList.add('hidden');
            btnDownloadPdf.classList.add('hidden');
            btnGoToDraw.classList.add('hidden');
            btnGenCards.textContent = 'Gerar cartelas';
            btnGenCards.className = 'btn btn-primary btn-lg';
        }
        inputCardsQty.disabled = cardsLocked;
        btnGenCards.disabled = cardsLocked;

        // Atualiza Etapa 5: Banner do prêmio atual
        elPrizeProgress.textContent = 'Prêmio ' + currentOrder + ' de ' + totalPrizes;
        elPrizeDesc.textContent = activePrize.description;
        elPrizeRuleDetail.textContent = 'Regra deste prêmio: ' + Rules.describeMode(activePrize.game_mode, activePrize.rules);

        btnReprintPdfTop.classList.toggle('hidden', cardsCount < 1);
        btnEditCards.classList.toggle('hidden', cardsLocked);

        // Resumo final quando encerrado
        if (elDrawIllustrationStrip) {
            elDrawIllustrationStrip.classList.toggle('hidden', finished);
        }
        if (finished) {
            elFinalSummary.classList.remove('hidden');
            elFinalSummaryList.innerHTML = buildPrizesSummaryHtml(prizes, currentOrder, true);
        } else {
            elFinalSummary.classList.add('hidden');
        }

        // Lista de progresso de todos os prêmios (quando há mais de 1 prêmio)
        if (totalPrizes > 1) {
            elAllPrizesDetails.classList.remove('hidden');
            elAllPrizesList.innerHTML = buildPrizesSummaryHtml(prizes, currentOrder, finished);
        } else {
            elAllPrizesDetails.classList.add('hidden');
        }

        // Limpa resultado anterior de conferência ao trocar de prêmio
        if (prevPrizeOrder !== null && prevPrizeOrder !== currentOrder) {
            elCheckResult.classList.add('hidden');
            inputCheckCode.value = '';
        }

        // Bola atual
        elDrawCount.textContent = drawCount + ' de 75 bolas';
        elRemainingCount.textContent = '(' + remaining + ' restantes)';

        if (currentBall) {
            elBallCircle.className = 'ball-hero ball-active';
            elBallLetter.textContent = currentBall.letter;
            elBallNumber.textContent = Rules.pad2(currentBall.ball_number);
            elBallCaption.textContent =
                currentBall.draw_order + 'ª bola do ' + currentOrder + 'º prêmio: ' + currentBall.ball_label + ' (salva neste aparelho).';

            if (prevBall !== currentBall.ball_number || prevPrizeOrder !== currentOrder) {
                elBallCircle.classList.add('ball-pop');
                setTimeout(function () { elBallCircle.classList.remove('ball-pop'); }, 220);
            }
        } else {
            elBallCircle.className = 'ball-hero ball-empty';
            elBallLetter.textContent = '—';
            elBallNumber.textContent = 'Pronto';
            if (cardsCount < 1) {
                elBallCaption.textContent = 'Gere pelo menos uma cartela antes de sortear.';
            } else if (currentOrder > 1) {
                elBallCaption.textContent = 'Todos limparam as marcações das cartelas? Toque abaixo para sortear a 1ª bola do ' + currentOrder + 'º prêmio.';
            } else {
                elBallCaption.textContent = 'Quando todos estiverem com as cartelas em mãos, toque para sortear a primeira bola.';
            }
        }

        // Botões de sorteio, próximo prêmio e encerramento
        const cardsPending = (currentOrder === 1 && drawCount === 0 && round.status === 'setup' && cardsCount < 1);
        btnDraw.disabled = isDrawing || isAdvancingPrize || finished || allDrawn || cardsPending;
        if (finished) {
            btnDraw.textContent = 'Bingo encerrado';
        } else if (allDrawn) {
            btnDraw.textContent = 'Todas as 75 bolas sorteadas neste prêmio';
        } else if (cardsPending) {
            btnDraw.textContent = 'Gere pelo menos uma cartela antes de sortear';
        } else if (!isDrawing) {
            btnDraw.textContent = 'Sortear próxima bola';
        }

        if (hasNextPrize) {
            btnNextPrize.classList.remove('hidden');
            btnNextPrize.disabled = isDrawing || isAdvancingPrize;
            btnNextPrize.textContent = 'Ir para o próximo prêmio (' + (currentOrder + 1) + ' de ' + totalPrizes + ') →';
        } else {
            btnNextPrize.classList.add('hidden');
        }

        btnFinish.disabled = finished || isDrawing || isAdvancingPrize;
        if (finished) {
            btnFinish.textContent = 'Bingo encerrado';
        } else if (isLastPrize && totalPrizes > 1) {
            btnFinish.textContent = 'Encerrar bingo e ver resumo';
            btnFinish.className = 'btn btn-danger';
        } else {
            btnFinish.textContent = 'Encerrar bingo';
            btnFinish.className = 'btn btn-danger btn-sm';
        }

        renderHistory(drawnBalls);
        renderBoard(drawnBalls, currentBall);
        renderVerifications(round.verifications || []);

        // Lista de códigos clicáveis para conferência rápida
        if (cardsCount > 0) {
            elCodesDetails.classList.remove('hidden');
            elCodesCount.textContent = String(cardsCount);
            elCodesList.innerHTML = '';
            round.cards.forEach(function (c) {
                const chip = document.createElement('button');
                chip.type = 'button';
                chip.className = 'code-chip';
                chip.textContent = c.card_code;
                chip.title = 'Clique para preencher na conferência';
                chip.addEventListener('click', function () {
                    inputCheckCode.value = c.card_code;
                    inputCheckCode.focus();
                });
                elCodesList.appendChild(chip);
            });
        } else {
            elCodesDetails.classList.add('hidden');
        }
    }

    function renderCheckResult(res) {
        const card = res.card;
        const ev = res.evaluation;
        const isTie = Boolean(res.is_tie);
        const tiedCards = res.tied_cards || [];
        const isFullCard = ev.game_mode === Rules.MODE_FULL_CARD;

        elCheckResult.classList.remove('hidden', 'result-winner', 'result-tie', 'result-none');

        let statusClass = 'result-none';
        let titleText = isFullCard
            ? ('Cartela ' + card.card_code + ' — Ainda não completou a Cartela cheia')
            : ('Cartela ' + card.card_code + ' — Ainda não completou quina válida');
        let detailHtml = '';

        if (ev.is_winner && isTie) {
            statusClass = 'result-tie';
            titleText = 'EMPATE REGISTRADO — Cartela ' + card.card_code;
            detailHtml +=
                '<p><strong>Empate na ' + ev.winning_draw_order + 'ª bola (' + ev.winning_ball_label + ')!</strong> ' +
                'Cartelas empatadas nesta bola: <strong>' + tiedCards.join(', ') + '</strong>.</p>';
        } else if (ev.is_winner) {
            statusClass = 'result-winner';
            titleText = (isFullCard ? 'CARTELA CHEIA VÁLIDA!' : 'QUINA VÁLIDA!') + ' — Cartela ' + card.card_code;
            detailHtml +=
                '<p>Completou ' + (isFullCard ? 'a Cartela cheia' : 'quina válida') +
                ' na <strong>' + ev.winning_draw_order + 'ª bola (' + ev.winning_ball_label + ')</strong>. ' +
                'A rodada continua aberta até você avançar para o próximo prêmio ou encerrar.</p>';
        } else if (isFullCard) {
            detailHtml +=
                '<p>No modo <strong>Cartela cheia</strong>, ainda faltam <strong>' + ev.missing_numbers_count +
                ' de ' + ev.total_numbers_count + '</strong> números para vencer (centro livre já marcado).</p>';
        } else {
            detailHtml += '<p>Esta cartela ainda não completou nenhuma quina ativa nas regras deste prêmio.</p>';
        }

        if (ev.valid_winning_lines && ev.valid_winning_lines.length > 0) {
            detailHtml += '<ul class="check-lines-list">';
            ev.valid_winning_lines.forEach(function (line) {
                detailHtml +=
                    '<li><strong>' + escapeHtml(line.label) + '</strong> — fechou na ' +
                    line.completed_at_order + 'ª bola (' + escapeHtml(line.completed_ball_label) + ')</li>';
            });
            detailHtml += '</ul>';
        }

        if (!ev.is_winner && ev.inactive_completed_lines && ev.inactive_completed_lines.length > 0) {
            const labels = ev.inactive_completed_lines.map(function (l) { return l.label; }).join(', ');
            detailHtml += isFullCard
                ? '<p class="small-text"><strong>Observação:</strong> completou ' + escapeHtml(labels) + ', mas na modalidade <strong>Cartela cheia</strong> isso não conta como vitória.</p>'
                : '<p class="small-text"><strong>Observação:</strong> completou ' + escapeHtml(labels) + ', mas essa direção não vale neste prêmio.</p>';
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
                    gridHtml +=
                        '<div class="' + cls + '" title="Centro livre (já marcado)">' +
                        '<img src="' + escapeHtml(logoUrl) + '" alt="Livre — Gambare" class="mini-free-logo">' +
                        '<span>LIVRE</span></div>';
                } else {
                    gridHtml += '<div class="' + cls + '">' + (isFree ? 'LIVRE' : Rules.pad2(val)) + '</div>';
                }
            }
        }
        gridHtml += '</div>';

        elCheckResult.classList.add(statusClass);
        elCheckResult.innerHTML =
            '<h3 class="check-result-title">' + escapeHtml(titleText) + '</h3>' + detailHtml + gridHtml;
    }

    async function downloadLocalPdf(buttonEl) {
        if (!currentRound || !currentRound.cards || currentRound.cards.length === 0) return;
        buttonEl.disabled = true;
        const origLabel = buttonEl.textContent;
        buttonEl.textContent = 'Gerando PDF...';
        try {
            const blob = await Pdf.generatePdfBlob(currentRound, logoUrl);
            const url = URL.createObjectURL(blob);
            const filename = 'bingando-cartelas-local-' + currentRound.cards.length + '.pdf';

            const a = document.createElement('a');
            a.href = url;
            a.download = filename;
            a.rel = 'noopener';
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);

            window.setTimeout(function () { URL.revokeObjectURL(url); }, 60000);
        } catch (err) {
            showAlert(err.message || 'Não foi possível gerar o PDF offline.', 'error');
        } finally {
            buttonEl.disabled = false;
            buttonEl.textContent = origLabel;
        }
    }

    // Eventos Etapa 4: Cartelas
    formGenCards.addEventListener('submit', async function (ev) {
        ev.preventDefault();
        hideAlert();
        if (!currentRound) return;

        const totalBallsAll = Rules.totalBallsDrawnAllPrizes(currentRound);
        if (currentRound.status !== 'setup' || totalBallsAll > 0) {
            showAlert('Não é possível alterar cartelas depois da primeira bola.', 'error');
            return;
        }

        const qty = parseInt(inputCardsQty.value, 10);
        if (isNaN(qty) || qty < 1 || qty > 200) {
            showAlert('Escolha entre 1 e 200 cartelas.', 'warning');
            return;
        }

        if (currentRound.cards.length > 0) {
            const ok = window.confirm(
                'Atenção: já existem ' + currentRound.cards.length + ' cartela(s) gerada(s) neste aparelho.\n\n' +
                'Se você já imprimiu ou baixou o PDF, substituir agora vai gerar novos números e códigos e invalidar as cartelas anteriores.\n\n' +
                'Deseja realmente substituir as cartelas?'
            );
            if (!ok) return;
        }

        try {
            const cards = Rules.generateCardsSet(qty);
            const next = Rules.normalizeRound(currentRound);
            next.cards = cards;
            next.updated_at = new Date().toISOString();
            const saved = await DB.saveActiveRound(next);
            preferredStep = 'cards';
            renderRound(saved);
            showAlert(qty + ' cartela(s) gerada(s) e salva(s) neste aparelho! Baixe o PDF ou clique em "Ir para o sorteio".', 'success');
        } catch (err) {
            showAlert(err.message || 'Erro ao gerar cartelas.', 'error');
        }
    });

    btnDownloadPdf.addEventListener('click', function () {
        downloadLocalPdf(btnDownloadPdf);
    });

    btnReprintPdfTop.addEventListener('click', function () {
        downloadLocalPdf(btnReprintPdfTop);
    });

    btnGoToDraw.addEventListener('click', function () {
        if (!currentRound || currentRound.cards.length < 1) {
            showAlert('Gere pelo menos uma cartela antes de ir para o sorteio.', 'warning');
            return;
        }
        hideAlert();
        preferredStep = 'draw';
        try {
            window.history.replaceState({}, '', 'local.php');
        } catch (_) {}
        renderRound(currentRound);
        window.scrollTo({ top: 0, behavior: 'smooth' });
    });

    btnEditCards.addEventListener('click', function () {
        if (!currentRound || currentRound.status !== 'setup' || Rules.totalBallsDrawnAllPrizes(currentRound) > 0) return;
        hideAlert();
        preferredStep = 'cards';
        renderRound(currentRound);
        window.scrollTo({ top: 0, behavior: 'smooth' });
    });

    // Sorteio local: grava no IndexedDB ANTES de exibir e bloqueia toque duplo
    btnDraw.addEventListener('click', async function () {
        if (isDrawing || isAdvancingPrize || !currentRound) return;
        hideAlert();

        const expectedCount = currentRound.drawn_balls.length;
        const expectedPrizeOrder = currentRound.current_prize_order;
        const transition = Rules.drawNextBallOnRound(currentRound, expectedCount, expectedPrizeOrder);
        if (!transition.ok) {
            showAlert(transition.error, transition.code === 'STALE_STATE' ? 'warning' : 'error');
            return;
        }

        isDrawing = true;
        btnDraw.disabled = true;
        btnDraw.textContent = 'Salvando bola...';

        try {
            const saved = await DB.saveActiveRound(transition.next_round);
            preferredStep = 'draw';
            renderRound(saved);
        } catch (err) {
            showAlert('Não foi possível gravar a bola no aparelho. Nenhuma bola foi exibida: ' + (err.message || ''), 'error');
        } finally {
            isDrawing = false;
            if (currentRound) renderRound(currentRound);
        }
    });

    // Ir para o próximo prêmio (mantém histórico e ganhadores dos prêmios anteriores!)
    btnNextPrize.addEventListener('click', async function () {
        if (!currentRound || isDrawing || isAdvancingPrize) return;
        const prizes = currentRound.prizes || [];
        const nextOrder = currentRound.current_prize_order + 1;
        const nextPrize = prizes.find(function (p) { return p.prize_order === nextOrder; });
        if (!nextPrize) return;

        const ok = window.confirm(
            'Avançar para o ' + nextOrder + 'º prêmio (' + nextPrize.description + ')?\n\n' +
            '• Avise todos os participantes para LIMPAREM as marcações.\n' +
            '• As MESMAS cartelas impressas continuam valendo.\n' +
            '• Apenas o quadro e as bolas serão reiniciados para o novo prêmio — o histórico e os ganhadores do prêmio anterior ficam salvos.'
        );
        if (!ok) return;

        isAdvancingPrize = true;
        btnNextPrize.disabled = true;
        hideAlert();

        try {
            const res = Rules.nextPrizeOnRound(currentRound, currentRound.current_prize_order);
            if (!res.ok) {
                showAlert(res.error, 'error');
                return;
            }
            const saved = await DB.saveActiveRound(res.next_round);
            elCheckResult.classList.add('hidden');
            inputCheckCode.value = '';
            renderRound(saved);
            showAlert(
                'Prêmio ' + nextOrder + ' de ' + prizes.length + ' iniciado! Avise a todos para limpar as marcações e reutilizar as mesmas cartelas.',
                'success'
            );
            window.scrollTo({ top: 0, behavior: 'smooth' });
        } catch (err) {
            showAlert(err.message || 'Erro ao avançar para o próximo prêmio.', 'error');
        } finally {
            isAdvancingPrize = false;
            if (currentRound) renderRound(currentRound);
        }
    });

    // Encerrar bingo (manual, com confirmação e resumo final)
    btnFinish.addEventListener('click', async function () {
        if (!currentRound || currentRound.status === 'finished') return;
        const total = (currentRound.prizes || []).length;
        const isLast = currentRound.current_prize_order >= total;
        const msg = isLast
            ? 'Deseja encerrar o bingo e exibir o resumo completo de todos os prêmios? Após encerrar, não será possível sortear novas bolas.'
            : 'Ainda existem prêmios seguintes configurados. Deseja encerrar o bingo inteiro agora?';
        if (!window.confirm(msg)) return;

        hideAlert();
        try {
            const next = Rules.finishLocalRound(currentRound);
            const saved = await DB.saveActiveRound(next);
            renderRound(saved);
            showAlert('Bingo encerrado! Veja o resumo dos prêmios abaixo.', 'info');
            window.scrollTo({ top: 0, behavior: 'smooth' });
        } catch (err) {
            showAlert(err.message || 'Erro ao encerrar o bingo.', 'error');
        }
    });

    // Conferência de cartela (no prêmio atual, sem encerrar automaticamente)
    formCheck.addEventListener('submit', async function (ev) {
        ev.preventDefault();
        hideAlert();
        if (!currentRound) return;

        const res = Rules.checkCardOnRound(currentRound, inputCheckCode.value);
        if (!res.ok) {
            elCheckResult.classList.add('hidden');
            showAlert(res.error, 'error');
            return;
        }

        try {
            const saved = await DB.saveActiveRound(res.next_round);
            renderRound(saved);
            renderCheckResult(res);
        } catch (err) {
            showAlert(err.message || 'Erro ao registrar conferência no aparelho.', 'error');
        }
    });

    // Exportar backup JSON
    btnExport.addEventListener('click', function () {
        if (!currentRound) return;
        hideAlert();
        try {
            const payload = Rules.exportBackupObject(currentRound);
            const json = JSON.stringify(payload, null, 2);
            const blob = new Blob([json], { type: 'application/json;charset=utf-8' });
            const url = URL.createObjectURL(blob);
            const stamp = new Date().toISOString().slice(0, 16).replace(/[:T]/g, '-');
            const a = document.createElement('a');
            a.href = url;
            a.download = 'bingando-backup-local-' + stamp + '.json';
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            window.setTimeout(function () { URL.revokeObjectURL(url); }, 30000);
            showAlert('Backup completo exportado com sucesso.', 'success');
        } catch (err) {
            showAlert(err.message || 'Erro ao exportar backup.', 'error');
        }
    });

    // Importar backup JSON sem sobrescrever rodada existente sem confirmação
    inputImport.addEventListener('change', async function () {
        hideAlert();
        const file = inputImport.files && inputImport.files[0];
        inputImport.value = '';
        if (!file) return;

        try {
            const text = await file.text();
            const parsed = JSON.parse(text);
            const importedRound = Rules.validateBackupObject(parsed);

            if (Rules.hasRoundProgress(currentRound)) {
                const curBalls = Rules.totalBallsDrawnAllPrizes(currentRound);
                const impBalls = Rules.totalBallsDrawnAllPrizes(importedRound);
                const ok = window.confirm(
                    'Já existe um bingo local salvo neste aparelho ("' + currentRound.title + '", ' +
                    currentRound.prizes.length + ' prêmio(s), ' + curBalls + ' bola(s), ' + currentRound.cards.length + ' cartela(s)).\n\n' +
                    'Deseja sobrescrever com o backup "' + importedRound.title + '" (' +
                    importedRound.prizes.length + ' prêmio(s), ' + impBalls + ' bola(s), ' + importedRound.cards.length + ' cartela(s))?'
                );
                if (!ok) {
                    showAlert('Importação cancelada. O bingo atual foi mantido intacto.', 'info');
                    return;
                }
            }

            elCheckResult.classList.add('hidden');
            preferredStep = 'auto';
            const saved = await DB.saveActiveRound(importedRound);
            renderRound(saved);
            showAlert('Backup importado e restaurado com sucesso!', 'success');
        } catch (err) {
            showAlert(err.message || 'Arquivo de backup inválido.', 'error');
        }
    });

    // Inicialização: restaura exatamente o prêmio e a bola salvos no IndexedDB
    async function init() {
        try {
            const saved = await DB.loadActiveRound();
            if (saved) {
                renderRound(saved);
            } else {
                const fresh = Rules.createEmptyRound('Bingando');
                renderRound(fresh);
            }
        } catch (err) {
            showAlert(err.message || 'Não foi possível acessar o armazenamento local (IndexedDB).', 'error');
        }
    }

    init();
})();
