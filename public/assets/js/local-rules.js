'use strict';

(function (global) {
    const MAX_BALLS = 75;
    const MAX_PRIZES = 20;
    const MODE_QUINA = 'quina';
    const MODE_FULL_CARD = 'full_card';
    const CODE_ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    const COLUMNS = [
        { letter: 'B', min: 1, max: 15 },
        { letter: 'I', min: 16, max: 30 },
        { letter: 'N', min: 31, max: 45 },
        { letter: 'G', min: 46, max: 60 },
        { letter: 'O', min: 61, max: 75 },
    ];

    function pad2(n) {
        return n < 10 ? '0' + n : String(n);
    }

    function pad3(n) {
        if (n < 10) return '00' + n;
        if (n < 100) return '0' + n;
        return String(n);
    }

    function secureRandomInt(maxExclusive) {
        if (maxExclusive <= 1) return 0;
        const cryptoObj = (typeof global !== 'undefined' && global.crypto) ? global.crypto : null;
        if (cryptoObj && typeof cryptoObj.getRandomValues === 'function') {
            const maxUint = 0xFFFFFFFF;
            const limit = maxUint - (maxUint % maxExclusive);
            const buf = new Uint32Array(1);
            let val = 0;
            do {
                cryptoObj.getRandomValues(buf);
                val = buf[0];
            } while (val >= limit);
            return val % maxExclusive;
        }
        return Math.floor(Math.random() * maxExclusive);
    }

    function generateUid() {
        const cryptoObj = (typeof global !== 'undefined' && global.crypto) ? global.crypto : null;
        if (cryptoObj && typeof cryptoObj.randomUUID === 'function') {
            return cryptoObj.randomUUID();
        }
        return 'local-' + Date.now() + '-' + secureRandomInt(99999999);
    }

    function letterForBall(ballNumber) {
        for (let i = 0; i < COLUMNS.length; i++) {
            if (ballNumber >= COLUMNS[i].min && ballNumber <= COLUMNS[i].max) {
                return COLUMNS[i].letter;
            }
        }
        throw new Error('Número de bola inválido: ' + ballNumber);
    }

    function formatBall(ballNumber) {
        return letterForBall(ballNumber) + '-' + pad2(ballNumber);
    }

    function isValidMode(mode) {
        return mode === MODE_QUINA || mode === MODE_FULL_CARD;
    }

    function modeLabel(mode) {
        if (mode === MODE_QUINA) return 'Quina';
        if (mode === MODE_FULL_CARD) return 'Cartela cheia';
        return 'Não definida';
    }

    function describeActiveRules(rules) {
        const labels = [];
        if (rules && rules.horizontal) labels.push('Horizontal');
        if (rules && rules.vertical) labels.push('Vertical');
        if (rules && rules.diagonal) labels.push('Diagonais');
        return labels;
    }

    function describeMode(gameMode, rules) {
        if (gameMode === MODE_FULL_CARD) {
            return 'Cartela cheia (todos os 24 números + centro livre)';
        }
        if (gameMode === MODE_QUINA) {
            const dirs = describeActiveRules(rules);
            return dirs.length > 0 ? ('Quina (' + dirs.join(', ') + ')') : 'Quina';
        }
        return 'A definir antes do 1º sorteio';
    }

    function secureShuffle(arr) {
        for (let i = arr.length - 1; i > 0; i--) {
            const j = secureRandomInt(i + 1);
            const tmp = arr[i];
            arr[i] = arr[j];
            arr[j] = tmp;
        }
        return arr;
    }

    function generateGrid() {
        const cols = [];
        for (let c = 0; c < 5; c++) {
            const pool = [];
            for (let n = COLUMNS[c].min; n <= COLUMNS[c].max; n++) {
                pool.push(n);
            }
            secureShuffle(pool);
            const needed = c === 2 ? 4 : 5;
            const picked = pool.slice(0, needed).sort(function (a, b) { return a - b; });
            if (c === 2) {
                cols[c] = [picked[0], picked[1], null, picked[2], picked[3]];
            } else {
                cols[c] = picked;
            }
        }

        const grid = [];
        for (let r = 0; r < 5; r++) {
            const row = [];
            for (let c = 0; c < 5; c++) {
                row.push(cols[c][r]);
            }
            grid.push(row);
        }
        return grid;
    }

    function generateCardCode(cardNumber) {
        let suffix = '';
        for (let i = 0; i < 4; i++) {
            suffix += CODE_ALPHABET[secureRandomInt(CODE_ALPHABET.length)];
        }
        return pad3(cardNumber) + '-' + suffix;
    }

    function normalizeCardCode(raw) {
        return String(raw || '').toUpperCase().replace(/\s+/g, '');
    }

    function generateCardsSet(quantity) {
        const qty = parseInt(quantity, 10);
        if (isNaN(qty) || qty < 1 || qty > 200) {
            throw new Error('Escolha entre 1 e 200 cartelas.');
        }

        const cards = [];
        const usedSigs = new Set();
        const usedCodes = new Set();

        for (let i = 1; i <= qty; i++) {
            let grid;
            let sig;
            let attempts = 0;
            do {
                attempts++;
                if (attempts > 100) {
                    throw new Error('Não foi possível gerar cartelas únicas suficientes.');
                }
                grid = generateGrid();
                sig = JSON.stringify(grid);
            } while (usedSigs.has(sig));
            usedSigs.add(sig);

            let code;
            do {
                code = generateCardCode(i);
            } while (usedCodes.has(code));
            usedCodes.add(code);

            cards.push({
                card_number: i,
                card_code: code,
                grid: grid,
                grid_signature: sig,
            });
        }
        return cards;
    }

    function buildQuinaCandidates() {
        const list = [];
        for (let r = 0; r < 5; r++) {
            const cells = [];
            for (let c = 0; c < 5; c++) cells.push([r, c]);
            list.push({ type: 'horizontal', label: 'Linha ' + (r + 1) + ' (horizontal)', cells });
        }
        for (let c = 0; c < 5; c++) {
            const cells = [];
            for (let r = 0; r < 5; r++) cells.push([r, c]);
            list.push({ type: 'vertical', label: 'Coluna ' + COLUMNS[c].letter + ' (vertical)', cells });
        }
        list.push({
            type: 'diagonal',
            label: 'Diagonal principal (↖↘)',
            cells: [[0, 0], [1, 1], [2, 2], [3, 3], [4, 4]],
        });
        list.push({
            type: 'diagonal',
            label: 'Diagonal secundária (↗↙)',
            cells: [[0, 4], [1, 3], [2, 2], [3, 1], [4, 0]],
        });
        return list;
    }

    function evaluateCard(grid, drawnBalls, activeRules, gameMode) {
        if (!isValidMode(gameMode)) {
            throw new Error('Modalidade inválida: ' + gameMode);
        }

        const orderByBall = {};
        const ballByOrder = {};
        (drawnBalls || []).forEach(function (b) {
            orderByBall[b.ball_number] = b.draw_order;
            ballByOrder[b.draw_order] = b.ball_number;
        });

        const markedCells = [];
        const winningCells = [];
        const allCells = [];
        let markedNumbersCount = 0;
        let totalNumbersCount = 0;
        let maxOrderAll = 0;

        for (let r = 0; r < 5; r++) {
            markedCells[r] = [];
            winningCells[r] = [];
            for (let c = 0; c < 5; c++) {
                allCells.push([r, c]);
                const val = grid[r][c];
                const isFree = (r === 2 && c === 2 && val === null);
                if (isFree) {
                    markedCells[r][c] = true;
                } else {
                    totalNumbersCount++;
                    const isDrawn = typeof val === 'number' && orderByBall[val] !== undefined;
                    markedCells[r][c] = isDrawn;
                    if (isDrawn) {
                        markedNumbersCount++;
                        if (orderByBall[val] > maxOrderAll) {
                            maxOrderAll = orderByBall[val];
                        }
                    }
                }
                winningCells[r][c] = false;
            }
        }

        const missingNumbersCount = totalNumbersCount - markedNumbersCount;
        const candidates = buildQuinaCandidates();
        const validWinningLines = [];
        const inactiveCompletedLines = [];

        function evalLine(line) {
            let maxOrd = 0;
            for (let i = 0; i < line.cells.length; i++) {
                const r = line.cells[i][0];
                const c = line.cells[i][1];
                if (!markedCells[r][c]) return null;
                const val = grid[r][c];
                if (typeof val === 'number') {
                    const ord = orderByBall[val];
                    if (ord > maxOrd) maxOrd = ord;
                }
            }
            if (maxOrd <= 0) return null;
            const completedBall = ballByOrder[maxOrd];
            return {
                type: line.type,
                label: line.label,
                cells: line.cells,
                completed_at_order: maxOrd,
                completed_ball_number: completedBall,
                completed_ball_label: formatBall(completedBall),
            };
        }

        if (gameMode === MODE_FULL_CARD) {
            candidates.forEach(function (line) {
                const res = evalLine(line);
                if (res) inactiveCompletedLines.push(res);
            });

            if (missingNumbersCount === 0 && maxOrderAll > 0) {
                const completedBall = ballByOrder[maxOrderAll];
                validWinningLines.push({
                    type: MODE_FULL_CARD,
                    label: 'Cartela cheia (todos os 24 números + centro livre)',
                    cells: allCells,
                    completed_at_order: maxOrderAll,
                    completed_ball_number: completedBall,
                    completed_ball_label: formatBall(completedBall),
                });
                for (let r = 0; r < 5; r++) {
                    for (let c = 0; c < 5; c++) {
                        winningCells[r][c] = true;
                    }
                }
            }
        } else {
            candidates.forEach(function (line) {
                const res = evalLine(line);
                if (!res) return;
                if (activeRules && activeRules[line.type]) {
                    validWinningLines.push(res);
                    line.cells.forEach(function (rc) {
                        winningCells[rc[0]][rc[1]] = true;
                    });
                } else {
                    inactiveCompletedLines.push(res);
                }
            });
            validWinningLines.sort(function (a, b) {
                return a.completed_at_order - b.completed_at_order;
            });
        }

        const firstWin = validWinningLines.length > 0 ? validWinningLines[0] : null;
        return {
            game_mode: gameMode,
            is_winner: validWinningLines.length > 0,
            winning_draw_order: firstWin ? firstWin.completed_at_order : null,
            winning_ball_number: firstWin ? firstWin.completed_ball_number : null,
            winning_ball_label: firstWin ? firstWin.completed_ball_label : null,
            valid_winning_lines: validWinningLines,
            inactive_completed_lines: inactiveCompletedLines,
            marked_cells: markedCells,
            winning_cells: winningCells,
            marked_numbers_count: markedNumbersCount,
            missing_numbers_count: missingNumbersCount,
            total_numbers_count: totalNumbersCount,
        };
    }

    function validatePrizesList(rawPrizes) {
        if (!Array.isArray(rawPrizes) || rawPrizes.length < 1 || rawPrizes.length > MAX_PRIZES) {
            throw new Error('Escolha entre 1 e ' + MAX_PRIZES + ' prêmios.');
        }

        return rawPrizes.map(function (p, idx) {
            const order = idx + 1;
            const desc = String(p && p.description ? p.description : '').replace(/\s+/g, ' ').trim().slice(0, 160);
            if (!desc) {
                throw new Error('Preencha a descrição do ' + order + 'º prêmio.');
            }
            const mode = p && typeof p.game_mode === 'string' ? p.game_mode.trim() : '';
            if (!isValidMode(mode)) {
                throw new Error('Escolha Quina ou Cartela cheia para o ' + order + 'º prêmio.');
            }
            const rules = {
                horizontal: Boolean(p.rules && p.rules.horizontal),
                vertical: Boolean(p.rules && p.rules.vertical),
                diagonal: Boolean(p.rules && p.rules.diagonal),
            };
            if (mode === MODE_QUINA && !rules.horizontal && !rules.vertical && !rules.diagonal) {
                throw new Error('No ' + order + 'º prêmio (Quina), marque pelo menos uma direção válida.');
            }
            return {
                prize_order: order,
                description: desc,
                game_mode: mode,
                rules: rules,
                status: 'pending',
                drawn_balls: [],
                verifications: [],
                started_at: null,
                finished_at: null,
            };
        });
    }

    /**
     * Garante compatibilidade com rodadas locais antigas (de 1 prêmio) e sincroniza os
     * campos do prêmio ativo no topo do objeto da rodada.
     */
    function normalizeRound(raw) {
        if (!raw || typeof raw !== 'object') return createEmptyRound('Bingando');
        const round = JSON.parse(JSON.stringify(raw));

        if (!Array.isArray(round.prizes) || round.prizes.length === 0) {
            if (isValidMode(round.game_mode)) {
                round.prizes = [{
                    prize_order: 1,
                    description: '1º prêmio',
                    is_legacy_placeholder: true,
                    game_mode: round.game_mode,
                    rules: {
                        horizontal: Boolean(round.rules && round.rules.horizontal),
                        vertical: Boolean(round.rules && round.rules.vertical),
                        diagonal: Boolean(round.rules && round.rules.diagonal),
                    },
                    status: round.status === 'finished' ? 'finished' : (round.status === 'running' ? 'running' : 'pending'),
                    drawn_balls: Array.isArray(round.drawn_balls) ? round.drawn_balls : [],
                    verifications: Array.isArray(round.verifications) ? round.verifications : [],
                    started_at: round.started_at || null,
                    finished_at: round.finished_at || null,
                }];
            } else {
                round.prizes = [];
            }
        }

        const totalPrizes = Math.max(1, round.prizes.length || 1);
        let curOrder = Number.isInteger(round.current_prize_order) ? round.current_prize_order : 1;
        if (curOrder < 1) curOrder = 1;
        if (round.prizes.length > 0 && curOrder > round.prizes.length) curOrder = round.prizes.length;
        round.current_prize_order = curOrder;
        round.total_prizes = totalPrizes;

        const activePrize = round.prizes.find(function (p) { return p.prize_order === curOrder; }) || null;
        if (activePrize) {
            activePrize.drawn_balls = Array.isArray(activePrize.drawn_balls) ? activePrize.drawn_balls : [];
            activePrize.verifications = Array.isArray(activePrize.verifications) ? activePrize.verifications : [];
            round.game_mode = activePrize.game_mode;
            round.rules = activePrize.rules;
            round.drawn_balls = activePrize.drawn_balls;
            round.verifications = activePrize.verifications;
        } else {
            round.drawn_balls = Array.isArray(round.drawn_balls) ? round.drawn_balls : [];
            round.verifications = Array.isArray(round.verifications) ? round.verifications : [];
        }

        round.cards = Array.isArray(round.cards) ? round.cards : [];
        return round;
    }

    function getActivePrize(round) {
        const norm = normalizeRound(round);
        return norm.prizes.find(function (p) { return p.prize_order === norm.current_prize_order; }) || null;
    }

    function totalBallsDrawnAllPrizes(round) {
        const norm = normalizeRound(round);
        if (norm.prizes.length === 0) return norm.drawn_balls.length;
        return norm.prizes.reduce(function (acc, p) {
            return acc + (Array.isArray(p.drawn_balls) ? p.drawn_balls.length : 0);
        }, 0);
    }

    function createEmptyRound(title) {
        const now = new Date().toISOString();
        return {
            id: 'active_round',
            round_uid: generateUid(),
            title: (title || 'Bingando').trim().slice(0, 120) || 'Bingando',
            status: 'setup',
            game_mode: null,
            rules: { horizontal: true, vertical: true, diagonal: true },
            current_prize_order: 1,
            total_prizes: 1,
            prizes: [],
            cards: [],
            drawn_balls: [],
            verifications: [],
            created_at: now,
            started_at: null,
            finished_at: null,
            updated_at: now,
        };
    }

    function createConfiguredRound(title, rawPrizes) {
        const cleanTitle = String(title || '').replace(/\s+/g, ' ').trim().slice(0, 120);
        if (!cleanTitle) {
            throw new Error('Informe o título do seu bingo.');
        }
        const prizes = validatePrizesList(rawPrizes);
        const now = new Date().toISOString();
        const first = prizes[0];
        return normalizeRound({
            id: 'active_round',
            round_uid: generateUid(),
            title: cleanTitle,
            status: 'setup',
            game_mode: first.game_mode,
            rules: first.rules,
            current_prize_order: 1,
            total_prizes: prizes.length,
            prizes: prizes,
            cards: [],
            drawn_balls: [],
            verifications: [],
            created_at: now,
            started_at: null,
            finished_at: null,
            updated_at: now,
        });
    }

    function hasRoundProgress(round) {
        if (!round) return false;
        const norm = normalizeRound(round);
        return Boolean(
            norm.game_mode !== null
            || norm.prizes.length > 0
            || norm.cards.length > 0
            || totalBallsDrawnAllPrizes(norm) > 0
            || norm.status !== 'setup'
        );
    }

    function drawNextBallOnRound(rawRound, expectedDrawCount, expectedPrizeOrder) {
        if (!rawRound) {
            return { ok: false, code: 'NO_ROUND', error: 'Nenhuma rodada ativa.' };
        }
        const round = normalizeRound(rawRound);

        if (round.status === 'finished') {
            return { ok: false, code: 'ROOM_FINISHED', error: 'Este bingo já foi encerrado.' };
        }
        if (expectedPrizeOrder !== undefined && expectedPrizeOrder !== null && round.current_prize_order !== expectedPrizeOrder) {
            return { ok: false, code: 'STALE_STATE', error: 'O bingo já avançou para outro prêmio.' };
        }
        if (!isValidMode(round.game_mode)) {
            return { ok: false, code: 'GAME_MODE_REQUIRED', error: 'Escolha e confirme a modalidade da rodada (Quina ou Cartela cheia) antes de sortear.' };
        }

        const drawCount = round.drawn_balls.length;
        if (round.current_prize_order === 1 && drawCount === 0 && round.status === 'setup' && round.cards.length < 1) {
            return { ok: false, code: 'CARDS_REQUIRED', error: 'Gere pelo menos uma cartela antes de sortear.' };
        }
        if (drawCount !== expectedDrawCount) {
            return { ok: false, code: 'STALE_STATE', error: 'O estado da rodada já foi atualizado. Nenhuma bola extra foi sorteada.' };
        }
        if (drawCount >= MAX_BALLS) {
            return { ok: false, code: 'ALL_BALLS_DRAWN', error: 'Todas as 75 bolas já foram sorteadas neste prêmio.' };
        }

        const used = new Set(round.drawn_balls.map(function (b) { return b.ball_number; }));
        const remaining = [];
        for (let n = 1; n <= MAX_BALLS; n++) {
            if (!used.has(n)) remaining.push(n);
        }
        if (remaining.length === 0) {
            return { ok: false, code: 'ALL_BALLS_DRAWN', error: 'Não há mais bolas disponíveis neste prêmio.' };
        }

        const picked = remaining[secureRandomInt(remaining.length)];
        const newOrder = drawCount + 1;
        const now = new Date().toISOString();
        const ball = {
            prize_order: round.current_prize_order,
            draw_order: newOrder,
            ball_number: picked,
            letter: letterForBall(picked),
            ball_label: formatBall(picked),
            drawn_at: now,
        };

        const nextRound = normalizeRound(round);
        const activePrize = nextRound.prizes.find(function (p) { return p.prize_order === nextRound.current_prize_order; });
        if (activePrize) {
            activePrize.drawn_balls.push(ball);
            activePrize.status = 'running';
            if (!activePrize.started_at) activePrize.started_at = now;
        }
        nextRound.drawn_balls = activePrize ? activePrize.drawn_balls : nextRound.drawn_balls.concat([ball]);
        nextRound.status = 'running';
        if (!nextRound.started_at) nextRound.started_at = now;
        nextRound.updated_at = now;

        return { ok: true, drawn_ball: ball, next_round: normalizeRound(nextRound) };
    }

    function nextPrizeOnRound(rawRound, expectedPrizeOrder) {
        const round = normalizeRound(rawRound);
        if (round.status === 'finished') {
            return { ok: false, code: 'ROOM_FINISHED', error: 'Este bingo já foi encerrado.' };
        }
        if (round.current_prize_order !== expectedPrizeOrder) {
            return { ok: false, code: 'STALE_STATE', error: 'O bingo já mudou de prêmio.' };
        }
        if (round.current_prize_order >= round.prizes.length) {
            return { ok: false, code: 'NO_NEXT_PRIZE', error: 'Este já é o último prêmio.' };
        }

        const now = new Date().toISOString();
        const nextRound = normalizeRound(round);
        const curPrize = nextRound.prizes.find(function (p) { return p.prize_order === nextRound.current_prize_order; });
        if (curPrize) {
            curPrize.status = 'finished';
            if (!curPrize.finished_at) curPrize.finished_at = now;
        }

        nextRound.current_prize_order = nextRound.current_prize_order + 1;
        nextRound.status = 'running';
        if (!nextRound.started_at) nextRound.started_at = now;
        nextRound.updated_at = now;

        return { ok: true, next_round: normalizeRound(nextRound) };
    }

    function finishLocalRound(rawRound) {
        const now = new Date().toISOString();
        const nextRound = normalizeRound(rawRound);
        const curPrize = nextRound.prizes.find(function (p) { return p.prize_order === nextRound.current_prize_order; });
        if (curPrize) {
            curPrize.status = 'finished';
            if (!curPrize.finished_at) curPrize.finished_at = now;
        }
        nextRound.status = 'finished';
        nextRound.finished_at = now;
        nextRound.updated_at = now;
        return normalizeRound(nextRound);
    }

    function checkCardOnRound(rawRound, rawCardCode) {
        const round = normalizeRound(rawRound);
        if (!isValidMode(round.game_mode)) {
            return { ok: false, code: 'GAME_MODE_REQUIRED', error: 'Confirme a modalidade da rodada antes de conferir cartelas.' };
        }
        const code = normalizeCardCode(rawCardCode);
        if (!code) {
            return { ok: false, code: 'INVALID_CARD_CODE', error: 'Informe o código impresso na cartela (ex.: 001-K7M4).' };
        }

        const card = round.cards.find(function (c) {
            return normalizeCardCode(c.card_code) === code;
        });
        if (!card) {
            return { ok: false, code: 'CARD_NOT_FOUND', error: 'Cartela "' + code + '" não encontrada neste bingo local.' };
        }

        const evaluation = evaluateCard(card.grid, round.drawn_balls, round.rules, round.game_mode);
        const nextRound = normalizeRound(round);
        const activePrize = nextRound.prizes.find(function (p) { return p.prize_order === nextRound.current_prize_order; });
        let isTie = false;
        let tiedCards = [];

        if (evaluation.is_winner) {
            const winOrder = evaluation.winning_draw_order;
            const winBall = evaluation.winning_ball_number;
            const verifs = activePrize ? activePrize.verifications : nextRound.verifications;

            const othersSameBall = verifs.filter(function (v) {
                return v.winning_draw_order === winOrder && v.card_code !== card.card_code;
            });
            isTie = othersSameBall.length > 0;

            const existingIdx = verifs.findIndex(function (v) {
                return v.card_code === card.card_code;
            });

            if (existingIdx >= 0) {
                verifs[existingIdx].checked_at_draw_order = round.drawn_balls.length;
                verifs[existingIdx].winning_lines = evaluation.valid_winning_lines;
                verifs[existingIdx].is_tie = Boolean(verifs[existingIdx].is_tie || isTie);
                isTie = verifs[existingIdx].is_tie;
            } else {
                verifs.push({
                    prize_order: nextRound.current_prize_order,
                    card_code: card.card_code,
                    checked_at_draw_order: round.drawn_balls.length,
                    winning_draw_order: winOrder,
                    winning_ball_number: winBall,
                    winning_ball_label: formatBall(winBall),
                    winning_lines: evaluation.valid_winning_lines,
                    is_tie: isTie,
                    verified_at: new Date().toISOString(),
                });
            }

            if (isTie) {
                verifs.forEach(function (v) {
                    if (v.winning_draw_order === winOrder) {
                        v.is_tie = true;
                        tiedCards.push(v.card_code);
                    }
                });
            }

            verifs.sort(function (a, b) {
                return a.winning_draw_order - b.winning_draw_order;
            });
        }

        return {
            ok: true,
            card: card,
            evaluation: evaluation,
            is_tie: isTie,
            tied_cards: tiedCards,
            next_round: normalizeRound(nextRound),
        };
    }

    function exportBackupObject(round) {
        return {
            format: 'bingando_local_backup',
            version: 1,
            exported_at: new Date().toISOString(),
            round: normalizeRound(round),
        };
    }

    function validateBallsArray(rawBalls, prizeOrder) {
        const seen = new Set();
        return (Array.isArray(rawBalls) ? rawBalls : []).map(function (b, idx) {
            const num = b && Number.isInteger(b.ball_number) ? b.ball_number : -1;
            if (num < 1 || num > MAX_BALLS || seen.has(num)) {
                throw new Error('Histórico de bolas inválido ou duplicado no backup.');
            }
            seen.add(num);
            return {
                prize_order: prizeOrder,
                draw_order: idx + 1,
                ball_number: num,
                letter: letterForBall(num),
                ball_label: formatBall(num),
                drawn_at: typeof b.drawn_at === 'string' ? b.drawn_at : new Date().toISOString(),
            };
        });
    }

    function validateBackupObject(rawObj) {
        if (!rawObj || typeof rawObj !== 'object') {
            throw new Error('Arquivo de backup inválido (JSON não reconhecido).');
        }
        if (rawObj.format !== 'bingando_local_backup' || rawObj.version !== 1 || !rawObj.round || typeof rawObj.round !== 'object') {
            throw new Error('Este arquivo não é um backup válido do Bingando local.');
        }

        const r = rawObj.round;
        const validStatuses = ['setup', 'running', 'finished'];
        if (!validStatuses.includes(r.status)) {
            throw new Error('Status da rodada inválido no backup.');
        }
        if (r.game_mode !== null && !isValidMode(r.game_mode)) {
            throw new Error('Modalidade da rodada inválida no backup.');
        }
        if (!Array.isArray(r.cards) || !Array.isArray(r.drawn_balls)) {
            throw new Error('Cartelas ou histórico ausentes no backup.');
        }

        const seenCodes = new Set();
        const cleanCards = r.cards.map(function (c, idx) {
            if (!c || typeof c.card_code !== 'string' || !Array.isArray(c.grid) || c.grid.length !== 5) {
                throw new Error('Estrutura de cartela inválida no backup.');
            }
            const normCode = normalizeCardCode(c.card_code);
            if (!normCode || seenCodes.has(normCode)) {
                throw new Error('Código de cartela duplicado ou vazio no backup.');
            }
            seenCodes.add(normCode);
            for (let row = 0; row < 5; row++) {
                if (!Array.isArray(c.grid[row]) || c.grid[row].length !== 5) {
                    throw new Error('Grade 5x5 inválida no backup.');
                }
                for (let col = 0; col < 5; col++) {
                    const val = c.grid[row][col];
                    if (row === 2 && col === 2) {
                        if (val !== null) throw new Error('Centro livre inválido no backup.');
                    } else if (!Number.isInteger(val) || val < COLUMNS[col].min || val > COLUMNS[col].max) {
                        throw new Error('Número de cartela fora da faixa B-I-N-G-O no backup.');
                    }
                }
            }
            return {
                card_number: Number.isInteger(c.card_number) ? c.card_number : (idx + 1),
                card_code: normCode,
                grid: c.grid,
                grid_signature: JSON.stringify(c.grid),
            };
        });

        let cleanPrizes = [];
        if (Array.isArray(r.prizes) && r.prizes.length > 0) {
            cleanPrizes = r.prizes.map(function (p, idx) {
                const order = idx + 1;
                if (!p || !isValidMode(p.game_mode)) {
                    throw new Error('Modalidade inválida no ' + order + 'º prêmio do backup.');
                }
                return {
                    prize_order: order,
                    description: String(p.description || (order + 'º prêmio')).trim().slice(0, 160),
                    game_mode: p.game_mode,
                    rules: {
                        horizontal: Boolean(p.rules && p.rules.horizontal),
                        vertical: Boolean(p.rules && p.rules.vertical),
                        diagonal: Boolean(p.rules && p.rules.diagonal),
                    },
                    status: ['pending', 'running', 'finished'].includes(p.status) ? p.status : 'pending',
                    drawn_balls: validateBallsArray(p.drawn_balls, order),
                    verifications: Array.isArray(p.verifications) ? p.verifications : [],
                    started_at: typeof p.started_at === 'string' ? p.started_at : null,
                    finished_at: typeof p.finished_at === 'string' ? p.finished_at : null,
                };
            });
        }

        const cleanBalls = validateBallsArray(r.drawn_balls, Number.isInteger(r.current_prize_order) ? r.current_prize_order : 1);

        return normalizeRound({
            id: 'active_round',
            round_uid: typeof r.round_uid === 'string' && r.round_uid ? r.round_uid : generateUid(),
            title: String(r.title || 'Bingando').trim().slice(0, 120) || 'Bingando',
            status: r.status,
            game_mode: r.game_mode,
            rules: {
                horizontal: Boolean(r.rules && r.rules.horizontal),
                vertical: Boolean(r.rules && r.rules.vertical),
                diagonal: Boolean(r.rules && r.rules.diagonal),
            },
            current_prize_order: Number.isInteger(r.current_prize_order) ? r.current_prize_order : 1,
            total_prizes: Math.max(1, cleanPrizes.length || 1),
            prizes: cleanPrizes,
            cards: cleanCards,
            drawn_balls: cleanBalls,
            verifications: Array.isArray(r.verifications) ? r.verifications : [],
            created_at: typeof r.created_at === 'string' ? r.created_at : new Date().toISOString(),
            started_at: typeof r.started_at === 'string' ? r.started_at : null,
            finished_at: typeof r.finished_at === 'string' ? r.finished_at : null,
            updated_at: new Date().toISOString(),
        });
    }

    const api = {
        MAX_BALLS,
        MAX_PRIZES,
        MODE_QUINA,
        MODE_FULL_CARD,
        COLUMNS,
        pad2,
        letterForBall,
        formatBall,
        isValidMode,
        modeLabel,
        describeActiveRules,
        describeMode,
        normalizeCardCode,
        generateCardsSet,
        evaluateCard,
        validatePrizesList,
        normalizeRound,
        getActivePrize,
        totalBallsDrawnAllPrizes,
        createEmptyRound,
        createConfiguredRound,
        hasRoundProgress,
        drawNextBallOnRound,
        nextPrizeOnRound,
        finishLocalRound,
        checkCardOnRound,
        exportBackupObject,
        validateBackupObject,
    };

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = api;
    } else {
        global.BingandoLocalRules = api;
    }
})(typeof window !== 'undefined' ? window : globalThis);
