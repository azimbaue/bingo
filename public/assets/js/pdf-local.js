'use strict';

/**
 * Gerador de PDF A4 (210 x 297 mm) 100% offline em JavaScript puro — zero CDN, zero dependências.
 * Produz exatamente 4 cartelas por folha A4 na vertical (grade 2 x 2) com margens seguras de 10 mm,
 * linhas de corte, fundo branco, números grandes, nome "Bingando", código único, centro livre com
 * logo oficial proporcional da Gambare, seção compacta "Premiação" na ordem exata de inclusão
 * (com anexo completo ao final se exceder) e crédito discreto no rodapé.
 */
(function (global) {
    const MM_TO_PT = 72 / 25.4;
    const PAGE_W_MM = 210.0;
    const PAGE_H_MM = 297.0;
    const PAGE_W_PT = PAGE_W_MM * MM_TO_PT;
    const PAGE_H_PT = PAGE_H_MM * MM_TO_PT;

    function pt(mm) {
        return mm * MM_TO_PT;
    }

    function f(n) {
        return Number(n).toFixed(2);
    }

    function yPdf(yMm) {
        return PAGE_H_PT - pt(yMm);
    }

    // Mapeamento UTF-8 -> WinAnsiEncoding (códigos 128..255) para acentos do português e ponto médio
    const WIN_ANSI_MAP = {
        'Á': 0xC1, 'À': 0xC0, 'Â': 0xC2, 'Ã': 0xC3, 'É': 0xC9, 'Ê': 0xCA,
        'Í': 0xCD, 'Ó': 0xD3, 'Ô': 0xD4, 'Õ': 0xD5, 'Ú': 0xDA, 'Ç': 0xC7,
        'á': 0xE1, 'à': 0xE0, 'â': 0xE2, 'ã': 0xE3, 'é': 0xE9, 'ê': 0xEA,
        'í': 0xED, 'ó': 0xF3, 'ô': 0xF4, 'õ': 0xF5, 'ú': 0xFA, 'ç': 0xE7,
        'º': 0xBA, 'ª': 0xAA, '·': 0xB7, '•': 0xB7, '–': 0x2D, '—': 0x2D, '…': 0x2E,
    };

    function encodePdfString(str) {
        const s = String(str || '');
        let out = '(';
        for (let i = 0; i < s.length; i++) {
            const ch = s[i];
            const code = s.charCodeAt(i);
            if (ch === '\\' || ch === '(' || ch === ')') {
                out += '\\' + ch;
            } else if (code >= 32 && code <= 126) {
                out += ch;
            } else if (WIN_ANSI_MAP[ch] !== undefined) {
                const oct = WIN_ANSI_MAP[ch].toString(8).padStart(3, '0');
                out += '\\' + oct;
            } else {
                out += ' ';
            }
        }
        out += ')';
        return out;
    }

    // Largura aproximada (em 1/1000 em) para Helvetica / Helvetica-Bold
    function estimateTextWidthMm(text, fontSizePt, isBold) {
        const s = String(text || '');
        let units = 0;
        for (let i = 0; i < s.length; i++) {
            const ch = s[i];
            if (ch === ' ') units += 278;
            else if ('iIl1.,:;|!·•'.includes(ch)) units += isBold ? 290 : 278;
            else if ('fjtJ()[]-ºª'.includes(ch)) units += 360;
            else if ('mwMW'.includes(ch)) units += isBold ? 890 : 840;
            else if (ch >= 'A' && ch <= 'Z') units += isBold ? 710 : 670;
            else if (ch >= '0' && ch <= '9') units += 556;
            else units += isBold ? 575 : 535;
        }
        const widthPt = (units / 1000) * fontSizePt;
        return widthPt / MM_TO_PT;
    }

    function wrapTextToWidth(text, maxWidthMm, fontSizePt, isBold) {
        const clean = String(text || '').replace(/\s+/g, ' ').trim();
        if (!clean) return [];
        const safeW = maxWidthMm * 0.96;
        const words = clean.split(' ');
        const lines = [];
        let current = '';

        for (let i = 0; i < words.length; i++) {
            const word = words[i];
            const candidate = current ? (current + ' ' + word) : word;
            if (estimateTextWidthMm(candidate, fontSizePt, isBold) <= safeW) {
                current = candidate;
                continue;
            }
            if (current) {
                lines.push(current);
                current = '';
            }
            if (estimateTextWidthMm(word, fontSizePt, isBold) > safeW) {
                let chunk = '';
                for (let j = 0; j < word.length; j++) {
                    const ch = word[j];
                    if (chunk && estimateTextWidthMm(chunk + ch, fontSizePt, isBold) > safeW) {
                        lines.push(chunk);
                        chunk = ch;
                    } else {
                        chunk += ch;
                    }
                }
                current = chunk;
            } else {
                current = word;
            }
        }
        if (current) lines.push(current);
        return lines;
    }

    function truncateText(text, maxLen) {
        const s = String(text || '');
        return s.length <= maxLen ? s : (s.slice(0, maxLen - 3) + '...');
    }

    function pad2(n) {
        return n < 10 ? '0' + n : String(n);
    }

    function pad3(n) {
        if (n < 10) return '00' + n;
        if (n < 100) return '0' + n;
        return String(n);
    }

    function extractPrizesForPdf(round) {
        const raw = Array.isArray(round && round.prizes) ? round.prizes : [];
        if (raw.length === 0) return [];

        const clean = [];
        let seq = 0;
        for (let i = 0; i < raw.length; i++) {
            const p = raw[i];
            if (!p || typeof p !== 'object' || p.is_legacy_placeholder) continue;
            const desc = String(p.description || '').trim();
            if (!desc) continue;
            seq++;
            const order = (Number.isInteger(p.prize_order) && p.prize_order > 0) ? p.prize_order : seq;
            let modeLabel = '';
            if (p.game_mode === 'full_card') modeLabel = 'Cartela cheia';
            else if (p.game_mode === 'quina') modeLabel = 'Quina';
            const formatted = order + 'º prêmio: ' + desc + (modeLabel ? (' · ' + modeLabel) : '');
            clean.push({
                prize_order: order,
                description: desc,
                mode_label: modeLabel,
                formatted: formatted,
            });
        }

        // Nunca inventa seção de premiação para rodada antiga sem lista real de prêmios
        if (clean.length === 1 && clean[0].description.toLowerCase() === '1º prêmio') {
            return [];
        }

        return clean;
    }

    function buildPrizeLayout(prizes, maxTextW) {
        if (!prizes || prizes.length === 0) {
            return { mode: 'none', lines: [], overflow: false, total_prizes: 0 };
        }

        const wrappedAll = [];
        for (let i = 0; i < prizes.length; i++) {
            const ls = wrapTextToWidth(prizes[i].formatted, maxTextW, 6.2, false);
            for (let j = 0; j < ls.length; j++) wrappedAll.push(ls[j]);
        }

        if (wrappedAll.length <= 4) {
            return { mode: 'compact', lines: wrappedAll, overflow: false, total_prizes: prizes.length };
        }
        if (wrappedAll.length <= 7) {
            return { mode: 'expanded', lines: wrappedAll, overflow: false, total_prizes: prizes.length };
        }
        return {
            mode: 'expanded',
            lines: wrappedAll.slice(0, 6),
            overflow: true,
            total_prizes: prizes.length,
        };
    }

    function formatCompactRules(round) {
        if (Array.isArray(round.prizes) && round.prizes.length > 1) {
            return round.prizes.length + ' prêmios · Mesmas cartelas';
        }
        if (round.game_mode === 'full_card') {
            return 'Modalidade: Cartela cheia';
        }
        if (round.game_mode === 'quina') {
            const labels = [];
            if (round.rules && round.rules.horizontal) labels.push('Horizontal');
            if (round.rules && round.rules.vertical) labels.push('Vertical');
            if (round.rules && round.rules.diagonal) labels.push('Diagonais');
            return labels.length > 0 ? ('Quina: ' + labels.join(', ')) : 'Modalidade: Quina';
        }
        return 'Bingo 75 bolas · Centro livre';
    }

    function loadLogoJpegOffline(logoUrl) {
        return new Promise(function (resolve) {
            if (typeof document === 'undefined' || typeof Image === 'undefined' || !logoUrl) {
                resolve(null);
                return;
            }
            const img = new Image();
            img.onload = function () {
                try {
                    const origW = img.naturalWidth || img.width;
                    const origH = img.naturalHeight || img.height;
                    if (!origW || !origH) { resolve(null); return; }
                    const ratio = origW / origH;
                    const maxDim = 240;
                    let dstW = origW;
                    let dstH = origH;
                    if (origW >= origH && origW > maxDim) {
                        dstW = maxDim;
                        dstH = Math.max(1, Math.round(maxDim / ratio));
                    } else if (origH > maxDim) {
                        dstH = maxDim;
                        dstW = Math.max(1, Math.round(maxDim * ratio));
                    }
                    const canvas = document.createElement('canvas');
                    canvas.width = dstW;
                    canvas.height = dstH;
                    const ctx = canvas.getContext('2d');
                    if (!ctx) { resolve(null); return; }
                    ctx.fillStyle = '#FFFFFF';
                    ctx.fillRect(0, 0, dstW, dstH);
                    ctx.drawImage(img, 0, 0, dstW, dstH);
                    const dataUrl = canvas.toDataURL('image/jpeg', 0.92);
                    const base64 = dataUrl.split(',')[1];
                    if (!base64) { resolve(null); return; }
                    const binStr = atob(base64);
                    const bytes = new Uint8Array(binStr.length);
                    for (let i = 0; i < binStr.length; i++) {
                        bytes[i] = binStr.charCodeAt(i);
                    }
                    resolve({ bytes: bytes, width: dstW, height: dstH, ratio: ratio });
                } catch (_) {
                    resolve(null);
                }
            };
            img.onerror = function () {
                resolve(null);
            };
            img.src = logoUrl;
        });
    }

    function createDrawHelpers(ops) {
        return {
            setStrokeGray(g) { ops.push(f(g) + ' G'); },
            setFillGray(g) { ops.push(f(g) + ' g'); },
            setLineWidthMm(w) { ops.push(f(pt(w)) + ' w'); },
            rectMm(x, y, w, h, mode) {
                ops.push([f(pt(x)), f(yPdf(y + h)), f(pt(w)), f(pt(h)), 're', mode].join(' '));
            },
            lineMm(x1, y1, x2, y2) {
                ops.push([f(pt(x1)), f(yPdf(y1)), 'm', f(pt(x2)), f(yPdf(y2)), 'l S'].join(' '));
            },
            textInBox(text, x, y, w, h, sizePt, isBold, align) {
                const fontKey = isBold ? '/F2' : '/F1';
                const tw = estimateTextWidthMm(text, sizePt, isBold);
                let tx = x;
                if (align === 'C') tx = x + (w - tw) / 2;
                else if (align === 'R') tx = x + w - tw;
                const fontHeightMm = (sizePt * 0.72) / MM_TO_PT;
                const baselineY = y + (h + fontHeightMm) / 2;
                ops.push('BT');
                ops.push(fontKey + ' ' + f(sizePt) + ' Tf');
                ops.push(f(pt(tx)) + ' ' + f(yPdf(baselineY)) + ' Td');
                ops.push(encodePdfString(text) + ' Tj');
                ops.push('ET');
            },
            drawLogoMm(x, y, w, h) {
                ops.push('q');
                ops.push([f(pt(w)), '0 0', f(pt(h)), f(pt(x)), f(yPdf(y + h)), 'cm'].join(' '));
                ops.push('/Im1 Do');
                ops.push('Q');
            },
        };
    }

    function buildPageStream(pageCards, roomTitle, rulesText, prizeLayout, hasLogo, logoRatio) {
        const ops = [];
        const d = createDrawHelpers(ops);

        const slots = [
            [10.0, 10.0],
            [110.0, 10.0],
            [10.0, 154.0],
            [110.0, 154.0],
        ];

        const mode = prizeLayout.mode;
        let headerH, bingoHeaderH, cellH, premioH, footerH, numberFontPt, bingoFontPt, centerLogoMaxH;
        if (mode === 'compact') {
            headerH = 16.0;
            bingoHeaderH = 10.0;
            cellH = 16.2;
            premioH = 17.0;
            footerH = 9.0;
            numberFontPt = 17.5;
            bingoFontPt = 14.5;
            centerLogoMaxH = 9.6;
        } else if (mode === 'expanded') {
            headerH = 15.5;
            bingoHeaderH = 9.5;
            cellH = 14.4;
            premioH = 27.0;
            footerH = 9.0;
            numberFontPt = 16.5;
            bingoFontPt = 14.0;
            centerLogoMaxH = 8.4;
        } else {
            headerH = 19.0;
            bingoHeaderH = 11.0;
            cellH = 18.4;
            premioH = 0.0;
            footerH = 11.0;
            numberFontPt = 19.0;
            bingoFontPt = 15.5;
            centerLogoMaxH = 11.4;
        }

        const cardWidth = 90.0;
        const gridH = cellH * 5.0;
        const totalH = headerH + bingoHeaderH + gridH + premioH + footerH; // 133.0 mm
        const colW = cardWidth / 5.0; // 18.0 mm

        for (let s = 0; s < pageCards.length; s++) {
            const card = pageCards[s];
            const x = slots[s][0];
            const y = slots[s][1];

            // Fundo branco + moldura escura nítida
            d.setStrokeGray(0.08);
            d.setFillGray(1.0);
            d.setLineWidthMm(0.55);
            d.rectMm(x, y, cardWidth, totalH, 'B');

            // Cabeçalho
            const codeBoxW = 34.0;
            const titleAreaW = cardWidth - codeBoxW; // 56.0 mm

            let subtitleLine = 'Diversão em família';
            if (roomTitle && roomTitle.toLowerCase() !== 'bingando' && roomTitle.toLowerCase() !== 'bingo recreativo') {
                subtitleLine = truncateText(roomTitle, 28);
            }

            d.setFillGray(0.06);
            if (mode === 'none') {
                d.textInBox('Bingando', x + 2.5, y + 1.8, titleAreaW - 3.5, 5.4, 12.5, true, 'L');
                d.textInBox(subtitleLine, x + 2.5, y + 7.5, titleAreaW - 3.5, 3.8, 6.8, false, 'L');
                d.textInBox(truncateText(rulesText, 42), x + 2.5, y + 12.0, titleAreaW - 3.0, 3.8, 6.0, false, 'L');
            } else {
                d.textInBox('Bingando', x + 2.5, y + 1.5, titleAreaW - 3.5, 4.8, 11.5, true, 'L');
                d.textInBox(subtitleLine, x + 2.5, y + 6.5, titleAreaW - 3.5, 3.6, 6.6, false, 'L');
                d.textInBox(truncateText(rulesText, 42), x + 2.5, y + 10.4, titleAreaW - 3.0, 3.4, 5.8, false, 'L');
            }

            const codeX = x + titleAreaW;
            d.setLineWidthMm(0.3);
            d.lineMm(codeX, y, codeX, y + headerH);

            d.textInBox('CÓDIGO', codeX, y + (mode === 'none' ? 2.6 : 1.8), codeBoxW, 3.6, 6.2, false, 'C');
            d.textInBox(card.card_code, codeX, y + (mode === 'none' ? 7.6 : 6.2), codeBoxW, 6.8, 10.2, true, 'C');

            // Faixa B-I-N-G-O
            let curY = y + headerH;
            const letters = ['B', 'I', 'N', 'G', 'O'];
            d.setLineWidthMm(0.4);
            for (let c = 0; c < 5; c++) {
                d.setFillGray(1.0);
                d.rectMm(x + c * colW, curY, colW, bingoHeaderH, 'B');
                d.setFillGray(0.06);
                d.textInBox(letters[c], x + c * colW, curY, colW, bingoHeaderH, bingoFontPt, true, 'C');
            }
            d.setLineWidthMm(0.65);
            d.lineMm(x, curY + bingoHeaderH, x + cardWidth, curY + bingoHeaderH);

            // Grade 5x5
            curY += bingoHeaderH;
            d.setLineWidthMm(0.32);
            for (let r = 0; r < 5; r++) {
                for (let c = 0; c < 5; c++) {
                    const cellX = x + c * colW;
                    const cellY = curY + r * cellH;
                    const val = card.grid[r][c];

                    d.setFillGray(1.0);
                    d.rectMm(cellX, cellY, colW, cellH, 'B');
                    d.setFillGray(0.06);

                    if (r === 2 && c === 2 && val === null) {
                        if (hasLogo) {
                            const maxLogoW = colW - 4.0;
                            let cH = centerLogoMaxH;
                            let cW = cH * logoRatio;
                            if (cW > maxLogoW && logoRatio > 0) {
                                cW = maxLogoW;
                                cH = cW / logoRatio;
                            }
                            const cX = cellX + (colW - cW) / 2;
                            const topPad = Math.max(0.9, (cellH - cH - 3.6) / 2);
                            const cY = cellY + topPad;
                            d.drawLogoMm(cX, cY, cW, cH);
                            d.setFillGray(0.06);
                            d.textInBox('LIVRE', cellX, cY + cH + 0.5, colW, 3.2, mode === 'expanded' ? 5.8 : 6.2, true, 'C');
                        } else {
                            d.setLineWidthMm(0.22);
                            d.rectMm(cellX + 1.4, cellY + 1.4, colW - 2.8, cellH - 2.8, 'S');
                            d.setLineWidthMm(0.32);
                            d.textInBox('LIVRE', cellX, cellY + (cellH * 0.22), colW, 4.4, mode === 'expanded' ? 8.5 : 9.5, true, 'C');
                            d.textInBox('(MARCADO)', cellX, cellY + (cellH * 0.54), colW, 3.4, 5.5, false, 'C');
                        }
                    } else {
                        d.textInBox(pad2(val), cellX, cellY, colW, cellH, numberFontPt, true, 'C');
                    }
                }
            }

            // Seção compacta "Premiação" (somente quando há prêmios)
            const afterGridY = curY + gridH;
            if (premioH > 0) {
                d.setStrokeGray(0.08);
                d.setLineWidthMm(0.35);
                d.lineMm(x, afterGridY, x + cardWidth, afterGridY);

                const padX = 2.4;
                const innerW = cardWidth - padX * 2;
                d.setFillGray(0.06);
                d.textInBox('Premiação', x + padX, afterGridY + 1.0, innerW, 3.2, 6.6, true, 'L');

                const lineH = 2.95;
                let pY = afterGridY + 4.4;
                for (let li = 0; li < prizeLayout.lines.length; li++) {
                    if ((pY + lineH) > (afterGridY + premioH - 0.5)) break;
                    d.textInBox(prizeLayout.lines[li], x + padX, pY, innerW, lineH, 6.2, false, 'L');
                    pY += lineH;
                }
                if (prizeLayout.overflow) {
                    const note = 'Ver lista completa (' + prizeLayout.total_prizes + ' prêmios) na última folha deste PDF.';
                    d.textInBox(note, x + padX, Math.min(pY, afterGridY + premioH - 3.4), innerW, 3.0, 6.0, true, 'L');
                }
            }

            // Rodapé da cartela
            const footerY = afterGridY + premioH;
            d.setStrokeGray(0.08);
            d.setLineWidthMm(0.25);
            d.lineMm(x, footerY, x + cardWidth, footerY);

            const textY = footerY + (footerH - 4.2) / 2;
            d.setFillGray(0.10);
            d.textInBox('Cartela #' + pad3(card.card_number), x + 2.4, textY, 24.0, 4.2, 6.5, false, 'L');

            if (hasLogo) {
                let lH = footerH >= 10.0 ? 6.8 : 5.8;
                let lW = Math.min(13.0, lH * logoRatio);
                if (lW >= 13.0 && logoRatio > 0) lH = lW / logoRatio;
                const lX = x + cardWidth - 2.2 - lW;
                const lY = footerY + (footerH - lH) / 2;
                d.drawLogoMm(lX, lY, lW, lH);
                d.setFillGray(0.10);
                d.textInBox('Desenvolvido por Gambare', lX - 38.0, textY, 36.5, 4.2, 6.1, false, 'R');
            } else {
                d.textInBox('Desenvolvido por Gambare', x + cardWidth - 46.0, textY, 43.6, 4.2, 6.3, false, 'R');
            }
        }

        // Linhas de corte tracejadas (margem segura de 10 mm)
        const hasBottomRow = pageCards.length > 2;
        d.setStrokeGray(0.16);
        d.setLineWidthMm(0.28);
        const dashLen = 3.0;
        const gapLen = 2.4;

        const yMid = 148.5;
        for (let cx = 10.0; cx < 200.0; cx += dashLen + gapLen) {
            const nx = Math.min(cx + dashLen, 200.0);
            if (nx < 94.0 || cx > 116.0) {
                d.lineMm(cx, yMid, nx, yMid);
            }
        }

        const xMid = 105.0;
        const endY = hasBottomRow ? 287.0 : 144.0;
        for (let cy = 10.0; cy < endY; cy += dashLen + gapLen) {
            const ny = Math.min(cy + dashLen, endY);
            if (ny < 144.0 || cy > 153.0) {
                d.lineMm(xMid, cy, xMid, ny);
            }
        }

        d.setFillGray(1.0);
        d.rectMm(95.0, yMid - 2.3, 20.0, 4.6, 'f');
        d.setFillGray(0.16);
        d.textInBox('CORTE', 95.0, yMid - 2.3, 20.0, 4.6, 6.5, false, 'C');

        return ops.join('\n') + '\n';
    }

    /**
     * Gera um ou mais streams de páginas A4 anexas com a lista completa e numerada de prêmios.
     */
    function buildFullPrizePagesStreams(roomTitle, prizes, hasLogo, logoRatio) {
        const marginX = 14.0;
        const contentW = 210.0 - marginX * 2; // 182 mm
        const maxY = 278.0;
        const lineH = 5.4;

        const pages = [];
        let ops = [];
        let d = null;
        let curY = 34.0;

        function startPage(isCont) {
            ops = [];
            d = createDrawHelpers(ops);
            d.setStrokeGray(0.08);
            d.setFillGray(0.06);
            const heading = isCont ? 'Bingando - Premiação completa (continuação)' : 'Bingando - Premiação completa';
            d.textInBox(heading, marginX, 14.0, contentW - 22.0, 7.5, 16.0, true, 'L');

            if (hasLogo) {
                let lh = 11.0;
                let lw = Math.min(18.0, lh * logoRatio);
                if (lw >= 18.0 && logoRatio > 0) lh = lw / logoRatio;
                d.drawLogoMm(210.0 - marginX - lw, 13.0, lw, lh);
                d.setFillGray(0.06);
            }

            const sub = (roomTitle || 'Diversão em família') + ' · Ordem exata dos prêmios da partida';
            d.textInBox(sub, marginX, 22.5, contentW, 5.0, 9.5, false, 'L');
            d.setLineWidthMm(0.5);
            d.lineMm(marginX, 29.0, 210.0 - marginX, 29.0);

            d.textInBox('Bingando - Desenvolvido por Gambare · Mesmas cartelas valem para todos os prêmios', marginX, 283.0, contentW, 4.5, 7.5, false, 'C');
            curY = 34.0;
        }

        startPage(false);
        for (let i = 0; i < prizes.length; i++) {
            const lines = wrapTextToWidth(prizes[i].formatted, contentW - 4.0, 10.5, true);
            const blockH = lines.length * lineH + 3.0;
            if ((curY + blockH) > maxY) {
                pages.push(ops.join('\n') + '\n');
                startPage(true);
            }
            for (let j = 0; j < lines.length; j++) {
                d.setFillGray(0.06);
                d.textInBox(lines[j], marginX + 2.0, curY, contentW - 4.0, lineH, 10.5, j === 0, 'L');
                curY += lineH;
            }
            d.setStrokeGray(0.78);
            d.setLineWidthMm(0.2);
            d.lineMm(marginX, curY + 1.2, 210.0 - marginX, curY + 1.2);
            curY += 3.0;
        }
        pages.push(ops.join('\n') + '\n');
        return pages;
    }

    function asciiBytes(str) {
        const arr = new Uint8Array(str.length);
        for (let i = 0; i < str.length; i++) {
            arr[i] = str.charCodeAt(i) & 0xFF;
        }
        return arr;
    }

    function concatBytes(chunks) {
        let total = 0;
        for (let i = 0; i < chunks.length; i++) total += chunks[i].length;
        const out = new Uint8Array(total);
        let offset = 0;
        for (let i = 0; i < chunks.length; i++) {
            out.set(chunks[i], offset);
            offset += chunks[i].length;
        }
        return out;
    }

    /**
     * Monta o binário PDF 1.4 completo em Uint8Array (síncrono, funciona no navegador e no Node.js).
     */
    function buildPdfBytes(round, logoJpeg) {
        const cards = Array.isArray(round.cards) ? round.cards : [];
        if (cards.length === 0) {
            throw new Error('Nenhuma cartela para gerar o PDF.');
        }

        const hasLogo = Boolean(logoJpeg && logoJpeg.bytes && logoJpeg.bytes.length > 0);
        const logoRatio = hasLogo ? (logoJpeg.ratio || 1.0) : 1.0;
        const roomTitle = String(round.title || '').trim();
        const rulesText = formatCompactRules(round);
        const prizes = extractPrizesForPdf(round);
        const prizeLayout = buildPrizeLayout(prizes, 85.2);

        const objects = [];
        function reserveObj() {
            objects.push(null);
            return objects.length;
        }
        function setObj(id, chunks) {
            objects[id - 1] = chunks;
        }

        const catalogId = reserveObj();
        const pagesId = reserveObj();
        const font1Id = reserveObj();
        const font2Id = reserveObj();
        const imageId = hasLogo ? reserveObj() : null;

        setObj(font1Id, [asciiBytes('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>')]);
        setObj(font2Id, [asciiBytes('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>')]);

        if (hasLogo && imageId !== null) {
            const imgHeader = '<< /Type /XObject /Subtype /Image /Width ' + logoJpeg.width +
                ' /Height ' + logoJpeg.height +
                ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ' + logoJpeg.bytes.length +
                ' >>\nstream\n';
            setObj(imageId, [asciiBytes(imgHeader), logoJpeg.bytes, asciiBytes('\nendstream')]);
        }

        const resources = hasLogo
            ? ('<< /Font << /F1 ' + font1Id + ' 0 R /F2 ' + font2Id + ' 0 R >> /XObject << /Im1 ' + imageId + ' 0 R >> >>')
            : ('<< /Font << /F1 ' + font1Id + ' 0 R /F2 ' + font2Id + ' 0 R >> >>');

        const pageIds = [];
        function addStreamPage(streamStr) {
            const streamBytes = asciiBytes(streamStr);
            const contentId = reserveObj();
            setObj(contentId, [
                asciiBytes('<< /Length ' + streamBytes.length + ' >>\nstream\n'),
                streamBytes,
                asciiBytes('endstream'),
            ]);
            const pageId = reserveObj();
            setObj(pageId, [asciiBytes(
                '<< /Type /Page /Parent ' + pagesId + ' 0 R ' +
                '/MediaBox [0 0 ' + f(PAGE_W_PT) + ' ' + f(PAGE_H_PT) + '] ' +
                '/Resources ' + resources + ' ' +
                '/Contents ' + contentId + ' 0 R >>'
            )]);
            pageIds.push(pageId);
        }

        for (let i = 0; i < cards.length; i += 4) {
            const slice = cards.slice(i, i + 4);
            addStreamPage(buildPageStream(slice, roomTitle, rulesText, prizeLayout, hasLogo, logoRatio));
        }

        if (prizeLayout.overflow && prizes.length > 0) {
            const annexStreams = buildFullPrizePagesStreams(roomTitle, prizes, hasLogo, logoRatio);
            for (let a = 0; a < annexStreams.length; a++) {
                addStreamPage(annexStreams[a]);
            }
        }

        const kidsStr = pageIds.map(function (id) { return id + ' 0 R'; }).join(' ');
        setObj(pagesId, [asciiBytes('<< /Type /Pages /Kids [' + kidsStr + '] /Count ' + pageIds.length + ' >>')]);
        setObj(catalogId, [asciiBytes('<< /Type /Catalog /Pages ' + pagesId + ' 0 R >>')]);

        const chunks = [];
        const offsets = [0];
        let pos = 0;

        function pushChunk(b) {
            chunks.push(b);
            pos += b.length;
        }

        pushChunk(asciiBytes('%PDF-1.4\n%\xE2\xE3\xCF\xD3\n'));

        for (let i = 0; i < objects.length; i++) {
            offsets.push(pos);
            pushChunk(asciiBytes((i + 1) + ' 0 obj\n'));
            for (let j = 0; j < objects[i].length; j++) {
                pushChunk(objects[i][j]);
            }
            pushChunk(asciiBytes('\nendobj\n'));
        }

        const xrefPos = pos;
        let xref = 'xref\n0 ' + (objects.length + 1) + '\n';
        xref += '0000000000 65535 f \n';
        for (let i = 1; i <= objects.length; i++) {
            xref += String(offsets[i]).padStart(10, '0') + ' 00000 n \n';
        }
        xref += 'trailer\n<< /Size ' + (objects.length + 1) + ' /Root ' + catalogId + ' 0 R >>\n';
        xref += 'startxref\n' + xrefPos + '\n%%EOF\n';
        pushChunk(asciiBytes(xref));

        return concatBytes(chunks);
    }

    async function generatePdfBlob(round, logoUrl) {
        const logoJpeg = await loadLogoJpegOffline(logoUrl || 'img/logo_gambare.png');
        const bytes = buildPdfBytes(round, logoJpeg);
        return new Blob([bytes], { type: 'application/pdf' });
    }

    const api = {
        buildPdfBytes,
        generatePdfBlob,
        loadLogoJpegOffline,
    };

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = api;
    } else {
        global.BingandoLocalPdf = api;
    }
})(typeof window !== 'undefined' ? window : globalThis);
