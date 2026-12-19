'use strict';

(function () {
    const publicCode = document.body.dataset.publicCode || '';
    const elAlert = document.getElementById('viewer-alert');
    const elTitle = document.getElementById('viewer-room-title');
    const elStatus = document.getElementById('viewer-status-badge');
    const elModeBadge = document.getElementById('viewer-mode-badge');
    const elLastSync = document.getElementById('viewer-last-sync');

    const elPrizeBanner = document.getElementById('viewer-prize-banner');
    const elPrizeProgress = document.getElementById('viewer-prize-progress');
    const elPrizeDesc = document.getElementById('viewer-prize-description');
    const elPrizeRuleDetail = document.getElementById('viewer-prize-rule-detail');

    const elFinalSummary = document.getElementById('viewer-final-summary');
    const elFinalSummaryList = document.getElementById('viewer-final-summary-list');
    const elDrawIllustrationStrip = document.getElementById('viewer-draw-illustration-strip');

    const elDrawCount = document.getElementById('viewer-draw-count');
    const elBallCircle = document.getElementById('viewer-ball-circle');
    const elBallLetter = document.getElementById('viewer-ball-letter');
    const elBallNumber = document.getElementById('viewer-ball-number');
    const elBallCaption = document.getElementById('viewer-ball-caption');
    const elHistoryCount = document.getElementById('viewer-history-count');
    const elHistory = document.getElementById('viewer-history-list');
    const elBoard = document.getElementById('viewer-bingo-board');
    const elVerifWrap = document.getElementById('viewer-verifications-wrap');
    const elVerifList = document.getElementById('viewer-verifications-list');
    const elAllPrizesDetails = document.getElementById('viewer-all-prizes-details');
    const elAllPrizesList = document.getElementById('viewer-all-prizes-list');

    const POLL_MS = 3000;
    let inFlight = false;
    let lastBallNumber = null;
    let lastPrizeOrder = null;

    function updateOfflineHints() {
        const isOffline = navigator.onLine === false;
        document.querySelectorAll('.offline-links-hint').forEach(function (el) {
            el.classList.toggle('hidden', !isOffline);
        });
    }
    window.addEventListener('online', updateOfflineHints);
    window.addEventListener('offline', updateOfflineHints);
    updateOfflineHints();

    function showAlert(msg, type) {
        elAlert.textContent = msg;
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

    function statusInfo(status) {
        if (status === 'running') return { text: 'Em andamento', cls: 'badge-running' };
        if (status === 'finished') return { text: 'Encerrado', cls: 'badge-finished' };
        return { text: 'Aguardando início', cls: 'badge-setup' };
    }

    function renderBoard(drawnBalls, currentBall) {
        const drawnSet = new Set((drawnBalls || []).map(function (b) { return b.ball_number; }));
        const latestNum = currentBall ? currentBall.ball_number : null;
        const rows = [
            { letter: 'B', min: 1, max: 15 },
            { letter: 'I', min: 16, max: 30 },
            { letter: 'N', min: 31, max: 45 },
            { letter: 'G', min: 46, max: 60 },
            { letter: 'O', min: 61, max: 75 },
        ];

        elBoard.innerHTML = '';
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
            elBoard.appendChild(rowEl);
        });
    }

    function renderHistory(drawnBalls) {
        const list = drawnBalls || [];
        if (elHistoryCount) elHistoryCount.textContent = String(list.length);
        elHistory.innerHTML = '';
        if (list.length === 0) {
            const li = document.createElement('li');
            li.className = 'muted empty-hint';
            li.textContent = 'Nenhuma bola sorteada ainda neste prêmio.';
            elHistory.appendChild(li);
            return;
        }

        const lastIdx = list.length - 1;
        list.forEach(function (ball, idx) {
            const isLatest = idx === lastIdx;
            const li = document.createElement('li');
            li.className = 'history-pill' + (isLatest ? ' is-latest' : '');
            if (isLatest) {
                li.setAttribute('aria-current', 'true');
            }

            const seq = document.createElement('span');
            seq.className = 'seq';
            seq.textContent = ball.draw_order + 'ª';

            const lbl = document.createElement('span');
            lbl.textContent = ball.ball_label;

            li.appendChild(seq);
            li.appendChild(lbl);

            if (isLatest) {
                const tag = document.createElement('span');
                tag.className = 'latest-tag';
                tag.textContent = '★ ÚLTIMA';
                li.appendChild(tag);
            }

            elHistory.appendChild(li);
        });
        elHistory.scrollTop = elHistory.scrollHeight;
    }

    function renderVerifications(verifications) {
        if (!verifications || verifications.length === 0) {
            elVerifWrap.classList.add('hidden');
            return;
        }

        elVerifWrap.classList.remove('hidden');
        elVerifList.innerHTML = '';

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

            const lines = (v.winning_lines || []).map(function (l) { return l.label; }).join(', ');
            const desc = document.createElement('div');
            desc.className = 'small-text';
            desc.textContent = 'Completou na ' + v.winning_draw_order + 'ª bola (' + v.winning_ball_label + ') • ' + lines;

            item.appendChild(top);
            item.appendChild(desc);
            elVerifList.appendChild(item);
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

            const winners = p.winners || p.verifications || [];
            let winnersHtml = '<span class="muted small-text">Nenhum ganhador conferido</span>';
            if (winners.length > 0) {
                winnersHtml = winners.map(function (w) {
                    return '<strong>' + escapeHtml(w.card_code) + '</strong>' +
                        (w.is_tie ? ' (empate na ' : ' (') + w.winning_draw_order + 'ª bola • ' + escapeHtml(w.winning_ball_label) + ')';
                }).join(', ');
            }

            return (
                '<div class="prize-summary-row' + (isCurrent ? ' is-current' : '') + '">' +
                    '<div class="prize-summary-top">' +
                        '<strong>' + p.prize_order + 'º prêmio: ' + escapeHtml(p.description) + '</strong>' +
                        '<span class="badge ' + badgeCls + '">' + statusText + '</span>' +
                    '</div>' +
                    '<div class="small-text muted">' +
                        'Regra: ' + escapeHtml(p.mode_summary || p.game_mode_description || p.game_mode_label || '') +
                        ' • ' + p.draw_count + ' bola(s) sorteada(s)' +
                    '</div>' +
                    '<div class="small-text">Ganhadores: ' + winnersHtml + '</div>' +
                '</div>'
            );
        }).join('');
    }

    function render(state) {
        const prizes = state.prizes || [];
        const totalPrizes = Math.max(1, state.total_prizes || prizes.length || 1);
        const curPrize = state.current_prize || null;
        const currentOrder = state.current_prize_order || (curPrize ? curPrize.prize_order : 1);
        const finished = state.status === 'finished';

        elTitle.textContent = state.title;
        document.title = state.title + ' • Bingando — Diversão em família';

        const st = statusInfo(state.status);
        elStatus.textContent = st.text;
        elStatus.className = 'badge ' + st.cls;

        if (elModeBadge) {
            if (state.game_mode === 'quina' || state.game_mode === 'full_card') {
                const modeShort = state.game_mode === 'quina' ? 'Quina' : 'Cartela cheia';
                elModeBadge.textContent = 'Prêmio ' + currentOrder + ' de ' + totalPrizes + ' • ' + modeShort;
                elModeBadge.className = 'badge badge-mode-confirmed';
            } else {
                elModeBadge.textContent = 'Modalidade: A definir';
                elModeBadge.className = 'badge badge-mode-pending';
            }
        }

        if (elPrizeBanner) {
            elPrizeBanner.classList.remove('hidden');
            elPrizeProgress.textContent = 'Prêmio ' + currentOrder + ' de ' + totalPrizes;
            elPrizeDesc.textContent = curPrize ? curPrize.description : state.title;
            elPrizeRuleDetail.textContent = 'Regra deste prêmio: ' + (state.game_mode_description || 'A definir');
        }

        if (elDrawIllustrationStrip) {
            elDrawIllustrationStrip.classList.toggle('hidden', finished);
        }
        if (finished && prizes.length > 0) {
            elFinalSummary.classList.remove('hidden');
            elFinalSummaryList.innerHTML = buildPrizesSummaryHtml(prizes, currentOrder, true);
        } else {
            elFinalSummary.classList.add('hidden');
        }

        if (totalPrizes > 1 && prizes.length > 0) {
            elAllPrizesDetails.classList.remove('hidden');
            elAllPrizesList.innerHTML = buildPrizesSummaryHtml(prizes, currentOrder, finished);
        } else {
            elAllPrizesDetails.classList.add('hidden');
        }

        elDrawCount.textContent = state.draw_count + ' de 75 bolas';

        if (state.current_ball) {
            const cb = state.current_ball;
            elBallCircle.className = 'ball-hero ball-hero-tv ball-active';
            elBallLetter.textContent = cb.letter;
            elBallNumber.textContent = pad2(cb.ball_number);
            elBallCaption.textContent = cb.draw_order + 'ª bola do ' + currentOrder + 'º prêmio: ' + cb.ball_label;

            if ((lastBallNumber !== null && lastBallNumber !== cb.ball_number) || (lastPrizeOrder !== null && lastPrizeOrder !== currentOrder)) {
                elBallCircle.classList.add('ball-pop');
                setTimeout(function () {
                    elBallCircle.classList.remove('ball-pop');
                }, 220);
            }
            lastBallNumber = cb.ball_number;
        } else {
            elBallCircle.className = 'ball-hero ball-hero-tv ball-empty';
            elBallLetter.textContent = '—';
            elBallNumber.textContent = 'Aguardando';
            if (currentOrder > 1) {
                elBallCaption.textContent = 'Limpe as marcações da sua cartela! Aguardando a 1ª bola do ' + currentOrder + 'º prêmio.';
            } else {
                elBallCaption.textContent = 'Aguardando o organizador sortear a primeira bola.';
            }
            lastBallNumber = null;
        }
        lastPrizeOrder = currentOrder;

        renderHistory(state.drawn_balls || []);
        renderBoard(state.drawn_balls || [], state.current_ball);
        renderVerifications(state.verifications || []);

        const now = new Date();
        elLastSync.textContent = 'Atualizado às ' + now.toLocaleTimeString('pt-BR');
    }

    async function poll() {
        if (inFlight) return;
        inFlight = true;
        try {
            const resp = await fetch('api.php?action=public_state&sala=' + encodeURIComponent(publicCode), {
                cache: 'no-store',
            });
            const data = await resp.json();
            if (!resp.ok || !data.ok) {
                showAlert(data.error || 'Sala não encontrada.', 'error');
                return;
            }
            hideAlert();
            render(data.state);
        } catch (_) {
            showAlert('Conexão instável — tentando atualizar novamente automaticamente...', 'warning');
        } finally {
            inFlight = false;
        }
    }

    if (!publicCode) {
        showAlert('Link inválido: informe o código da sala na URL (?sala=...).', 'error');
        return;
    }

    poll();
    window.setInterval(poll, POLL_MS);
})();
