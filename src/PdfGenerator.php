<?php
declare(strict_types=1);

namespace Bingo;

final class PdfGenerator
{
    /**
     * Gera o binário PDF A4 na vertical (210 x 297 mm) em grade 2x2 (4 cartelas por página),
     * com margens seguras de 10 mm para impressão em tamanho real, linhas de corte horizontal
     * e vertical entre as cartelas, fundo branco econômico, números grandes em alto contraste P&B,
     * nome "Bingando", centro livre com logo proporcional da Gambare, código individual e seção
     * compacta "Premiação" na ordem exata de inclusão (com anexo completo ao final se exceder).
     * Nunca inclui o segredo privado do organizador.
     *
     * @param array<string, mixed> $roomInfo
     * @param array<int, array<string, mixed>> $cards
     */
    public static function renderCardsPdf(array $roomInfo, array $cards): string
    {
        Bootstrap::loadFpdf();

        $preparedLogo = self::prepareGambareLogoForPdf();

        try {
            $pdf = new \FPDF('P', 'mm', 'A4');
            $pdf->SetAutoPageBreak(false);
            $pdf->SetMargins(0, 0, 0);
            $pdf->SetTitle(self::encode('Bingando - Cartelas'));
            $pdf->SetAuthor('Gambare');
            $pdf->SetCreator('Bingando - Desenvolvido por Gambare');

            $roomTitle = trim((string) ($roomInfo['title'] ?? ''));
            $rulesText = self::formatCompactRulesText($roomInfo);
            $prizes = self::extractPrizesForPdf($roomInfo);
            $prizeLayout = self::buildPrizeLayout($pdf, $prizes, 85.2);

            // Grade 2x2 em A4 vertical (210 x 297 mm) com margem segura de 10 mm em todos os lados:
            // - Largura de cada cartela: 90 mm (10 + 90 + 10 + 90 + 10 = 210 mm)
            // - Altura de cada cartela: 133 mm (10 + 133 + 11 + 133 + 10 = 297 mm)
            // - Linha de corte vertical em x = 105.0 mm; horizontal em y = 148.5 mm
            $slots = [
                [10.0, 10.0],   // Superior esquerda
                [110.0, 10.0],  // Superior direita
                [10.0, 154.0],  // Inferior esquerda
                [110.0, 154.0], // Inferior direita
            ];

            $total = count($cards);
            for ($i = 0; $i < $total; $i += 4) {
                $pdf->AddPage();

                $pageCardsCount = min(4, $total - $i);
                for ($s = 0; $s < $pageCardsCount; $s++) {
                    [$slotX, $slotY] = $slots[$s];
                    self::drawCard(
                        $pdf,
                        $cards[$i + $s],
                        $roomTitle,
                        $rulesText,
                        $prizeLayout,
                        $slotX,
                        $slotY,
                        $preparedLogo
                    );
                }

                // Linhas de corte entre as cartelas (dentro da área segura de impressão: 10 mm de margem)
                self::drawCutGrid($pdf, $pageCardsCount > 2);
            }

            // Se a lista de prêmios for excepcionalmente longa e não couber inteira na cartela,
            // anexa a lista completa e numerada ao final do mesmo PDF.
            if ($prizeLayout['overflow'] && $prizes !== []) {
                self::appendFullPrizeListPages($pdf, $roomTitle, $prizes, $preparedLogo);
            }

            return (string) $pdf->Output('S');
        } finally {
            if ($preparedLogo !== null && $preparedLogo['is_temp'] && is_file($preparedLogo['path'])) {
                @unlink($preparedLogo['path']);
            }
        }
    }

    /**
     * Extrai os prêmios salvos na ordem exata de inclusão (nunca ordena por nome ou modalidade).
     * Retorna vazio para salas antigas sem lista real de prêmios.
     *
     * @param array<string, mixed> $roomInfo
     * @return array<int, array{prize_order: int, description: string, mode_label: string, formatted: string}>
     */
    private static function extractPrizesForPdf(array $roomInfo): array
    {
        $raw = $roomInfo['prizes'] ?? [];
        if (!is_array($raw) || $raw === []) {
            return [];
        }

        $clean = [];
        $seq = 0;
        foreach ($raw as $item) {
            if (!is_array($item)) {
                continue;
            }
            if (!empty($item['is_legacy_placeholder'])) {
                continue;
            }
            $desc = trim((string) ($item['description'] ?? ''));
            if ($desc === '') {
                continue;
            }
            $seq++;
            $order = isset($item['prize_order']) && (int) $item['prize_order'] > 0
                ? (int) $item['prize_order']
                : $seq;
            $mode = (string) ($item['game_mode'] ?? '');
            $modeLabel = (string) ($item['game_mode_label'] ?? '');
            if ($modeLabel === '') {
                if ($mode === BingoRules::MODE_FULL_CARD) {
                    $modeLabel = 'Cartela cheia';
                } elseif ($mode === BingoRules::MODE_QUINA) {
                    $modeLabel = 'Quina';
                }
            }
            $formatted = $order . 'º prêmio: ' . $desc . ($modeLabel !== '' ? (' · ' . $modeLabel) : '');
            $clean[] = [
                'prize_order' => $order,
                'description' => $desc,
                'mode_label' => $modeLabel,
                'formatted' => $formatted,
            ];
        }

        // Nunca inventa seção de premiação para sala antiga com marcador genérico único
        if (
            count($clean) === 1
            && mb_strtolower($clean[0]['description'], 'UTF-8') === '1º prêmio'
        ) {
            return [];
        }

        return $clean;
    }

    /**
     * Calcula a disposição compacta da seção "Premiação" dentro do quadrante de 90 x 133 mm.
     *
     * @param array<int, array{prize_order: int, description: string, mode_label: string, formatted: string}> $prizes
     * @return array{mode: string, lines: array<int, string>, overflow: bool, total_prizes: int}
     */
    private static function buildPrizeLayout(\FPDF $pdf, array $prizes, float $maxTextW): array
    {
        if ($prizes === []) {
            return [
                'mode' => 'none',
                'lines' => [],
                'overflow' => false,
                'total_prizes' => 0,
            ];
        }

        $pdf->SetFont('Helvetica', '', 6.2);
        $wrappedAll = [];
        foreach ($prizes as $p) {
            foreach (self::wrapTextToWidth($pdf, $p['formatted'], $maxTextW) as $ln) {
                $wrappedAll[] = $ln;
            }
        }

        $totalLines = count($wrappedAll);
        if ($totalLines <= 4) {
            return [
                'mode' => 'compact',
                'lines' => $wrappedAll,
                'overflow' => false,
                'total_prizes' => count($prizes),
            ];
        }

        if ($totalLines <= 7) {
            return [
                'mode' => 'expanded',
                'lines' => $wrappedAll,
                'overflow' => false,
                'total_prizes' => count($prizes),
            ];
        }

        // Lista excepcionalmente longa: mantém 6 linhas legíveis + aviso claro apontando para o anexo no mesmo PDF
        $visible = array_slice($wrappedAll, 0, 6);
        return [
            'mode' => 'expanded',
            'lines' => $visible,
            'overflow' => true,
            'total_prizes' => count($prizes),
        ];
    }

    /**
     * Quebra um texto UTF-8 em linhas que cabem exatamente em $maxWidthMm usando a métrica real da fonte no FPDF.
     *
     * @return array<int, string>
     */
    private static function wrapTextToWidth(\FPDF $pdf, string $text, float $maxWidthMm): array
    {
        $text = preg_replace('/\s+/u', ' ', trim($text)) ?? trim($text);
        if ($text === '') {
            return [];
        }

        $words = explode(' ', $text);
        $lines = [];
        $current = '';

        foreach ($words as $word) {
            $candidate = $current === '' ? $word : ($current . ' ' . $word);
            if ($pdf->GetStringWidth(self::encode($candidate)) <= $maxWidthMm) {
                $current = $candidate;
                continue;
            }

            if ($current !== '') {
                $lines[] = $current;
                $current = '';
            }

            // Se uma palavra única já for maior que a largura, quebra por caractere
            if ($pdf->GetStringWidth(self::encode($word)) > $maxWidthMm) {
                $chars = preg_split('//u', $word, -1, PREG_SPLIT_NO_EMPTY) ?: str_split($word);
                $chunk = '';
                foreach ($chars as $ch) {
                    if ($chunk !== '' && $pdf->GetStringWidth(self::encode($chunk . $ch)) > $maxWidthMm) {
                        $lines[] = $chunk;
                        $chunk = $ch;
                    } else {
                        $chunk .= $ch;
                    }
                }
                $current = $chunk;
            } else {
                $current = $word;
            }
        }

        if ($current !== '') {
            $lines[] = $current;
        }

        return $lines;
    }

    /**
     * Desenha uma cartela no quadrante de 90.0 x 133.0 mm (colunas exatas de 18.0 mm).
     *
     * @param array<string, mixed> $card
     * @param array{mode: string, lines: array<int, string>, overflow: bool, total_prizes: int} $prizeLayout
     * @param array{path: string, is_temp: bool, ratio: float}|null $logoInfo
     */
    private static function drawCard(
        \FPDF $pdf,
        array $card,
        string $roomTitle,
        string $rulesText,
        array $prizeLayout,
        float $x,
        float $y,
        ?array $logoInfo
    ): void {
        $cardWidth = 90.0;
        $colW = $cardWidth / 5.0; // 18.0 mm

        // Geometria exata somando sempre 133.0 mm
        $mode = $prizeLayout['mode'];
        if ($mode === 'compact') {
            $headerH = 16.0;
            $bingoHeaderH = 10.0;
            $cellH = 16.2;      // 5 x 16.2 = 81.0 mm
            $premioH = 17.0;
            $footerH = 9.0;
            $numberFontPt = 17.5;
            $bingoFontPt = 14.5;
            $centerLogoMaxH = 9.6;
        } elseif ($mode === 'expanded') {
            $headerH = 15.5;
            $bingoHeaderH = 9.5;
            $cellH = 14.4;      // 5 x 14.4 = 72.0 mm
            $premioH = 27.0;
            $footerH = 9.0;
            $numberFontPt = 16.5;
            $bingoFontPt = 14.0;
            $centerLogoMaxH = 8.4;
        } else {
            // Modo legado (sem lista de prêmios): preserva exatamente a geometria original
            $headerH = 19.0;
            $bingoHeaderH = 11.0;
            $cellH = 18.4;      // 5 x 18.4 = 92.0 mm
            $premioH = 0.0;
            $footerH = 11.0;
            $numberFontPt = 19.0;
            $bingoFontPt = 15.5;
            $centerLogoMaxH = 11.4;
        }

        $gridH = $cellH * 5.0;
        $totalH = $headerH + $bingoHeaderH + $gridH + $premioH + $footerH; // 133.0 mm

        // Fundo branco em toda a cartela + borda escura nítida (econômico em tinta, alto contraste P&B)
        $pdf->SetDrawColor(20, 20, 20);
        $pdf->SetTextColor(15, 15, 15);
        $pdf->SetFillColor(255, 255, 255);
        $pdf->SetLineWidth(0.55);
        $pdf->Rect($x, $y, $cardWidth, $totalH, 'DF');

        // Cabeçalho: "Bingando" + subtítulo à esquerda (56 mm) e código único à direita (34 mm)
        $codeBoxW = 34.0;
        $titleAreaW = $cardWidth - $codeBoxW; // 56.0 mm

        $subtitleLine = 'Diversão em família';
        if ($roomTitle !== '' && strcasecmp($roomTitle, 'Bingando') !== 0 && strcasecmp($roomTitle, 'Bingo Recreativo') !== 0) {
            $subtitleLine = self::truncate($roomTitle, 28);
        }

        if ($mode === 'none') {
            $pdf->SetFont('Helvetica', 'B', 12.5);
            $pdf->SetXY($x + 2.5, $y + 1.8);
            $pdf->Cell($titleAreaW - 3.5, 5.4, self::encode('Bingando'), 0, 0, 'L');

            $pdf->SetFont('Helvetica', '', 6.8);
            $pdf->SetXY($x + 2.5, $y + 7.5);
            $pdf->Cell($titleAreaW - 3.5, 3.8, self::encode($subtitleLine), 0, 0, 'L');

            $pdf->SetFont('Helvetica', '', 6.0);
            $pdf->SetXY($x + 2.5, $y + 12.0);
            $pdf->Cell($titleAreaW - 3.0, 3.8, self::encode(self::truncate($rulesText, 42)), 0, 0, 'L');
        } else {
            $pdf->SetFont('Helvetica', 'B', 11.5);
            $pdf->SetXY($x + 2.5, $y + 1.5);
            $pdf->Cell($titleAreaW - 3.5, 4.8, self::encode('Bingando'), 0, 0, 'L');

            $pdf->SetFont('Helvetica', '', 6.6);
            $pdf->SetXY($x + 2.5, $y + 6.5);
            $pdf->Cell($titleAreaW - 3.5, 3.6, self::encode($subtitleLine), 0, 0, 'L');

            $pdf->SetFont('Helvetica', '', 5.8);
            $pdf->SetXY($x + 2.5, $y + 10.4);
            $pdf->Cell($titleAreaW - 3.0, 3.4, self::encode(self::truncate($rulesText, 42)), 0, 0, 'L');
        }

        // Caixa do código único da cartela
        $codeX = $x + $titleAreaW;
        $pdf->SetLineWidth(0.3);
        $pdf->Line($codeX, $y, $codeX, $y + $headerH);

        $pdf->SetFont('Helvetica', '', 6.2);
        $pdf->SetXY($codeX, $y + ($mode === 'none' ? 2.6 : 1.8));
        $pdf->Cell($codeBoxW, 3.6, self::encode('CÓDIGO'), 0, 0, 'C');

        $pdf->SetFont('Helvetica', 'B', 10.2);
        $pdf->SetXY($codeX, $y + ($mode === 'none' ? 7.6 : 6.2));
        $pdf->Cell($codeBoxW, 6.8, self::encode((string) $card['card_code']), 0, 0, 'C');

        // Faixa B-I-N-G-O com fundo branco e letras escuras grandes
        $curY = $y + $headerH;
        $letters = ['B', 'I', 'N', 'G', 'O'];
        $pdf->SetFillColor(255, 255, 255);
        $pdf->SetTextColor(15, 15, 15);
        $pdf->SetLineWidth(0.4);
        $pdf->SetFont('Helvetica', 'B', $bingoFontPt);

        for ($c = 0; $c < 5; $c++) {
            $pdf->SetXY($x + ($c * $colW), $curY);
            $pdf->Cell($colW, $bingoHeaderH, $letters[$c], 1, 0, 'C', true);
        }

        // Linha reforçada separando o cabeçalho B-I-N-G-O dos números
        $pdf->SetLineWidth(0.65);
        $pdf->Line($x, $curY + $bingoHeaderH, $x + $cardWidth, $curY + $bingoHeaderH);

        // Grade 5x5
        $curY += $bingoHeaderH;
        $pdf->SetTextColor(15, 15, 15);
        $pdf->SetFillColor(255, 255, 255);
        $pdf->SetLineWidth(0.32);

        /** @var array<int, array<int, int|null>> $grid */
        $grid = $card['grid'];

        for ($r = 0; $r < 5; $r++) {
            for ($c = 0; $c < 5; $c++) {
                $cellX = $x + ($c * $colW);
                $cellY = $curY + ($r * $cellH);
                $val = $grid[$r][$c] ?? null;

                $pdf->Rect($cellX, $cellY, $colW, $cellH, 'DF');

                if ($r === 2 && $c === 2 && $val === null) {
                    if ($logoInfo !== null) {
                        $maxLogoW = $colW - 4.0;
                        $centerLogoH = $centerLogoMaxH;
                        $centerLogoW = $centerLogoH * $logoInfo['ratio'];
                        if ($centerLogoW > $maxLogoW && $logoInfo['ratio'] > 0.0) {
                            $centerLogoW = $maxLogoW;
                            $centerLogoH = $centerLogoW / $logoInfo['ratio'];
                        }

                        $centerLogoX = $cellX + (($colW - $centerLogoW) / 2.0);
                        $topPad = max(0.9, ($cellH - $centerLogoH - 3.6) / 2.0);
                        $centerLogoY = $cellY + $topPad;
                        $pdf->Image($logoInfo['path'], $centerLogoX, $centerLogoY, $centerLogoW, $centerLogoH);

                        $pdf->SetFont('Helvetica', 'B', $mode === 'expanded' ? 5.8 : 6.2);
                        $pdf->SetXY($cellX, $centerLogoY + $centerLogoH + 0.5);
                        $pdf->Cell($colW, 3.2, self::encode('LIVRE'), 0, 0, 'C');
                    } else {
                        $pdf->SetLineWidth(0.22);
                        $pdf->Rect($cellX + 1.4, $cellY + 1.4, $colW - 2.8, $cellH - 2.8, 'D');
                        $pdf->SetLineWidth(0.32);

                        $pdf->SetFont('Helvetica', 'B', $mode === 'expanded' ? 8.5 : 9.5);
                        $pdf->SetXY($cellX, $cellY + ($cellH * 0.22));
                        $pdf->Cell($colW, 4.4, self::encode('LIVRE'), 0, 0, 'C');

                        $pdf->SetFont('Helvetica', '', 5.5);
                        $pdf->SetXY($cellX, $cellY + ($cellH * 0.54));
                        $pdf->Cell($colW, 3.4, self::encode('(MARCADO)'), 0, 0, 'C');
                    }
                } else {
                    $pdf->SetFont('Helvetica', 'B', $numberFontPt);
                    $pdf->SetXY($cellX, $cellY);
                    $pdf->Cell($colW, $cellH, sprintf('%02d', (int) $val), 0, 0, 'C');
                }
            }
        }

        // Seção compacta "Premiação" (exibida somente quando o bingo possui lista de prêmios)
        $afterGridY = $curY + $gridH;
        if ($premioH > 0.0) {
            self::drawPrizesSection($pdf, $x, $afterGridY, $cardWidth, $premioH, $prizeLayout);
        }

        // Rodapé da cartela: número sequencial à esquerda, crédito + logo discreta à direita
        $footerY = $afterGridY + $premioH;
        $pdf->SetDrawColor(20, 20, 20);
        $pdf->SetLineWidth(0.25);
        $pdf->Line($x, $footerY, $x + $cardWidth, $footerY);

        $pdf->SetTextColor(25, 25, 25);
        $textY = $footerY + (($footerH - 4.2) / 2.0);

        $pdf->SetFont('Helvetica', '', 6.5);
        $pdf->SetXY($x + 2.4, $textY);
        $pdf->Cell(24.0, 4.2, self::encode(sprintf('Cartela #%03d', (int) $card['card_number'])), 0, 0, 'L');

        $gambareUrl = 'https://www.instagram.com/gambare_solucoes_tecnologica/';

        if ($logoInfo !== null) {
            $logoH = $footerH >= 10.0 ? 6.8 : 5.8;
            $logoW = min(13.0, $logoH * $logoInfo['ratio']);
            if ($logoW >= 13.0 && $logoInfo['ratio'] > 0.0) {
                $logoH = $logoW / $logoInfo['ratio'];
            }
            $logoX = $x + $cardWidth - 2.2 - $logoW;
            $logoY = $footerY + (($footerH - $logoH) / 2.0);
            $pdf->Image($logoInfo['path'], $logoX, $logoY, $logoW, $logoH, '', $gambareUrl);

            $pdf->SetFont('Helvetica', '', 6.1);
            $pdf->SetXY($logoX - 38.0, $textY);
            $pdf->Cell(36.5, 4.2, self::encode('Desenvolvido por Gambare'), 0, 0, 'R', false, $gambareUrl);
        } else {
            $pdf->SetFont('Helvetica', '', 6.3);
            $pdf->SetXY($x + $cardWidth - 46.0, $textY);
            $pdf->Cell(43.6, 4.2, self::encode('Desenvolvido por Gambare'), 0, 0, 'R', false, $gambareUrl);
        }
    }

    /**
     * Desenha a seção compacta "Premiação" dentro da cartela, mantendo fundo branco e alto contraste P&B.
     *
     * @param array{mode: string, lines: array<int, string>, overflow: bool, total_prizes: int} $prizeLayout
     */
    private static function drawPrizesSection(
        \FPDF $pdf,
        float $x,
        float $y,
        float $w,
        float $h,
        array $prizeLayout
    ): void {
        $pdf->SetDrawColor(20, 20, 20);
        $pdf->SetLineWidth(0.35);
        $pdf->Line($x, $y, $x + $w, $y);

        $padX = 2.4;
        $innerW = $w - ($padX * 2.0);

        $pdf->SetTextColor(15, 15, 15);
        $pdf->SetFont('Helvetica', 'B', 6.6);
        $pdf->SetXY($x + $padX, $y + 1.0);
        $pdf->Cell($innerW, 3.2, self::encode('Premiação'), 0, 0, 'L');

        $lineH = 2.95;
        $cursorY = $y + 4.4;
        $pdf->SetFont('Helvetica', '', 6.2);

        foreach ($prizeLayout['lines'] as $line) {
            if (($cursorY + $lineH) > ($y + $h - 0.5)) {
                break;
            }
            $pdf->SetXY($x + $padX, $cursorY);
            $pdf->Cell($innerW, $lineH, self::encode($line), 0, 0, 'L');
            $cursorY += $lineH;
        }

        if ($prizeLayout['overflow']) {
            $pdf->SetFont('Helvetica', 'B', 6.0);
            $note = 'Ver lista completa (' . $prizeLayout['total_prizes'] . ' prêmios) na última folha deste PDF.';
            $pdf->SetXY($x + $padX, min($cursorY, $y + $h - 3.4));
            $pdf->Cell($innerW, 3.0, self::encode($note), 0, 0, 'L');
        }
    }

    /**
     * Anexa página(s) A4 com a lista completa e numerada de prêmios quando a lista excede o espaço da cartela.
     *
     * @param array<int, array{prize_order: int, description: string, mode_label: string, formatted: string}> $prizes
     * @param array{path: string, is_temp: bool, ratio: float}|null $logoInfo
     */
    private static function appendFullPrizeListPages(
        \FPDF $pdf,
        string $roomTitle,
        array $prizes,
        ?array $logoInfo
    ): void {
        $marginX = 14.0;
        $contentW = 210.0 - ($marginX * 2.0); // 182 mm
        $maxY = 278.0;

        $startPage = function (bool $isContinuation) use ($pdf, $roomTitle, $marginX, $contentW, $logoInfo): float {
            $pdf->AddPage();
            $pdf->SetDrawColor(20, 20, 20);
            $pdf->SetTextColor(15, 15, 15);

            $pdf->SetFont('Helvetica', 'B', 16);
            $pdf->SetXY($marginX, 14.0);
            $title = $isContinuation ? 'Bingando - Premiação completa (continuação)' : 'Bingando - Premiação completa';
            $pdf->Cell($contentW - 22.0, 7.5, self::encode($title), 0, 0, 'L');

            if ($logoInfo !== null) {
                $lh = 11.0;
                $lw = min(18.0, $lh * $logoInfo['ratio']);
                if ($lw >= 18.0 && $logoInfo['ratio'] > 0.0) {
                    $lh = $lw / $logoInfo['ratio'];
                }
                $pdf->Image($logoInfo['path'], 210.0 - $marginX - $lw, 13.0, $lw, $lh);
            }

            $sub = $roomTitle !== '' ? $roomTitle : 'Diversão em família';
            $pdf->SetFont('Helvetica', '', 9.5);
            $pdf->SetXY($marginX, 22.5);
            $pdf->Cell($contentW, 5.0, self::encode($sub . ' • Ordem exata dos prêmios da partida'), 0, 0, 'L');

            $pdf->SetLineWidth(0.5);
            $pdf->Line($marginX, 29.0, 210.0 - $marginX, 29.0);

            // Rodapé da página anexa
            $pdf->SetFont('Helvetica', '', 7.5);
            $pdf->SetXY($marginX, 283.0);
            $pdf->Cell($contentW, 4.5, self::encode('Bingando — Desenvolvido por Gambare • Mesmas cartelas valem para todos os prêmios'), 0, 0, 'C');

            return 34.0;
        };

        $curY = $startPage(false);
        $pdf->SetFont('Helvetica', '', 10.5);
        $lineH = 5.4;

        foreach ($prizes as $p) {
            $lines = self::wrapTextToWidth($pdf, $p['formatted'], $contentW - 4.0);
            $blockH = (count($lines) * $lineH) + 3.0;

            if (($curY + $blockH) > $maxY) {
                $curY = $startPage(true);
                $pdf->SetFont('Helvetica', '', 10.5);
            }

            foreach ($lines as $idx => $ln) {
                $pdf->SetFont('Helvetica', $idx === 0 ? 'B' : '', 10.5);
                $pdf->SetXY($marginX + 2.0, $curY);
                $pdf->Cell($contentW - 4.0, $lineH, self::encode($ln), 0, 0, 'L');
                $curY += $lineH;
            }
            $pdf->SetDrawColor(200, 200, 200);
            $pdf->SetLineWidth(0.2);
            $pdf->Line($marginX, $curY + 1.2, 210.0 - $marginX, $curY + 1.2);
            $curY += 3.0;
        }
    }

    /**
     * Desenha as linhas tracejadas de corte horizontal (y = 148.5 mm) e vertical (x = 105.0 mm)
     * mantendo margem segura de 10 mm em todas as bordas da folha A4.
     */
    private static function drawCutGrid(\FPDF $pdf, bool $hasBottomRow): void
    {
        $pdf->SetDrawColor(40, 40, 40);
        $pdf->SetLineWidth(0.28);

        $dashLen = 3.0;
        $gapLen = 2.4;

        // Linha tracejada horizontal no centro exato da folha (y = 148.5 mm)
        $yMid = 148.5;
        $x = 10.0;
        $endX = 200.0;
        while ($x < $endX) {
            $nextX = min($x + $dashLen, $endX);
            if ($nextX < 94.0 || $x > 116.0) {
                $pdf->Line($x, $yMid, $nextX, $yMid);
            }
            $x += $dashLen + $gapLen;
        }

        // Linha tracejada vertical no centro exato da folha (x = 105.0 mm)
        $xMid = 105.0;
        $y = 10.0;
        $endY = $hasBottomRow ? 287.0 : 144.0;
        while ($y < $endY) {
            $nextY = min($y + $dashLen, $endY);
            if ($nextY < 144.0 || $y > 153.0) {
                $pdf->Line($xMid, $y, $xMid, $nextY);
            }
            $y += $dashLen + $gapLen;
        }

        // Rótulo central discreto no cruzamento das linhas de corte
        $pdf->SetFont('Helvetica', '', 6.5);
        $pdf->SetTextColor(40, 40, 40);
        $pdf->SetFillColor(255, 255, 255);
        $pdf->SetXY(95.0, $yMid - 2.3);
        $pdf->Cell(20.0, 4.6, self::encode('CORTE'), 0, 0, 'C', true);
    }

    /**
     * @param array<string, mixed> $roomInfo
     */
    private static function formatCompactRulesText(array $roomInfo): string
    {
        $totalPrizes = (int) ($roomInfo['total_prizes'] ?? 1);
        if ($totalPrizes > 1) {
            return $totalPrizes . ' prêmios · Mesmas cartelas';
        }

        $mode = $roomInfo['game_mode'] ?? null;
        if ($mode === BingoRules::MODE_FULL_CARD) {
            return 'Modalidade: Cartela cheia';
        }
        if ($mode === BingoRules::MODE_QUINA) {
            $labels = (array) ($roomInfo['rules_labels'] ?? []);
            if ($labels !== []) {
                return 'Quina: ' . implode(', ', $labels);
            }
            return 'Modalidade: Quina';
        }

        $modeSummary = trim((string) ($roomInfo['mode_summary'] ?? ''));
        if ($modeSummary !== '') {
            return 'Regra: ' . $modeSummary;
        }
        return 'Bingo 75 bolas · Centro livre';
    }

    /**
     * Procura a logo oficial da Gambare em public/img/ (ou public/assets/img/) para incluir no PDF
     * sem redesenhar, esticar ou recolorir. Se for PNG com canal alfa e GD estiver ativo,
     * achata a transparência sobre fundo branco (mantendo proporção exata e otimizando peso do PDF).
     *
     * @return array{path: string, is_temp: bool, ratio: float}|null
     */
    private static function prepareGambareLogoForPdf(): ?array
    {
        $baseDir = Bootstrap::baseDir();
        $candidates = [];

        $docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? rtrim((string) $_SERVER['DOCUMENT_ROOT'], '/\\') : '';
        if ($docRoot !== '') {
            $candidates[] = $docRoot . DIRECTORY_SEPARATOR . 'img' . DIRECTORY_SEPARATOR . 'logo_gambare.png';
            $candidates[] = $docRoot . DIRECTORY_SEPARATOR . 'img' . DIRECTORY_SEPARATOR . 'logo_gambare.jpg';
            $candidates[] = $docRoot . DIRECTORY_SEPARATOR . 'img' . DIRECTORY_SEPARATOR . 'logo_gambare.jpeg';
        }

        $candidates = array_merge($candidates, [
            $baseDir . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'img' . DIRECTORY_SEPARATOR . 'logo_gambare.png',
            $baseDir . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'img' . DIRECTORY_SEPARATOR . 'logo_gambare.jpg',
            $baseDir . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'img' . DIRECTORY_SEPARATOR . 'logo_gambare.jpeg',
            dirname($baseDir) . DIRECTORY_SEPARATOR . 'public_html' . DIRECTORY_SEPARATOR . 'img' . DIRECTORY_SEPARATOR . 'logo_gambare.png',
            dirname($baseDir) . DIRECTORY_SEPARATOR . 'public_html' . DIRECTORY_SEPARATOR . 'bingo' . DIRECTORY_SEPARATOR . 'img' . DIRECTORY_SEPARATOR . 'logo_gambare.png',
            dirname($baseDir) . DIRECTORY_SEPARATOR . 'public_html' . DIRECTORY_SEPARATOR . 'img' . DIRECTORY_SEPARATOR . 'logo_gambare.jpg',
            $baseDir . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'img' . DIRECTORY_SEPARATOR . 'gambare-logo.png',
            $baseDir . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'img' . DIRECTORY_SEPARATOR . 'gambare-logo.jpg',
        ]);

        $found = null;
        foreach ($candidates as $full) {
            if (is_file($full)) {
                $found = $full;
                break;
            }
        }

        if ($found === null) {
            return null;
        }

        $info = @getimagesize($found);
        if ($info === false || $info[0] <= 0 || $info[1] <= 0) {
            return null;
        }

        $origW = (int) $info[0];
        $origH = (int) $info[1];
        $ratio = (float) $origW / (float) $origH;
        $mime = (string) ($info['mime'] ?? '');

        if ($mime === 'image/png' && self::pngHasAlpha($found)) {
            if (!function_exists('imagecreatefrompng') || !function_exists('imagecreatetruecolor')) {
                return null;
            }
            $src = @imagecreatefrompng($found);
            if ($src === false) {
                return null;
            }

            $maxDim = 240;
            if ($origW >= $origH && $origW > $maxDim) {
                $dstW = $maxDim;
                $dstH = max(1, (int) round($maxDim / $ratio));
            } elseif ($origH > $maxDim) {
                $dstH = $maxDim;
                $dstW = max(1, (int) round($maxDim * $ratio));
            } else {
                $dstW = $origW;
                $dstH = $origH;
            }

            $flat = imagecreatetruecolor($dstW, $dstH);
            $white = imagecolorallocate($flat, 255, 255, 255);
            imagefilledrectangle($flat, 0, 0, $dstW, $dstH, $white);
            imagealphablending($flat, true);
            imagecopyresampled($flat, $src, 0, 0, 0, 0, $dstW, $dstH, $origW, $origH);
            imagedestroy($src);

            $tmp = tempnam(sys_get_temp_dir(), 'gambare_logo_') . '.png';
            imagepng($flat, $tmp, 6);
            imagedestroy($flat);

            return ['path' => $tmp, 'is_temp' => true, 'ratio' => $ratio];
        }

        return ['path' => $found, 'is_temp' => false, 'ratio' => $ratio];
    }

    private static function pngHasAlpha(string $path): bool
    {
        $fh = @fopen($path, 'rb');
        if ($fh === false) {
            return false;
        }
        $header = fread($fh, 26);
        fclose($fh);
        if ($header === false || strlen($header) < 26) {
            return false;
        }
        $colorType = ord($header[25]);
        return ($colorType === 4 || $colorType === 6);
    }

    private static function encode(string $text): string
    {
        if (function_exists('iconv')) {
            $converted = @iconv('UTF-8', 'windows-1252//TRANSLIT//IGNORE', $text);
            if ($converted !== false) {
                return $converted;
            }
        }

        $map = [
            'Á' => "\xC1", 'À' => "\xC0", 'Â' => "\xC2", 'Ã' => "\xC3", 'É' => "\xC9", 'Ê' => "\xCA",
            'Í' => "\xCD", 'Ó' => "\xD3", 'Ô' => "\xD4", 'Õ' => "\xD5", 'Ú' => "\xDA", 'Ç' => "\xC7",
            'á' => "\xE1", 'à' => "\xE0", 'â' => "\xE2", 'ã' => "\xE3", 'é' => "\xE9", 'ê' => "\xEA",
            'í' => "\xED", 'ó' => "\xF3", 'ô' => "\xF4", 'õ' => "\xF5", 'ú' => "\xFA", 'ç' => "\xE7",
            'º' => "\xBA", 'ª' => "\xAA", '·' => "\xB7", '–' => '-', '—' => '-', '•' => "\xB7",
        ];
        return strtr($text, $map);
    }

    private static function truncate(string $text, int $maxLen): string
    {
        if (function_exists('mb_strlen') && function_exists('mb_substr')) {
            if (mb_strlen($text, 'UTF-8') <= $maxLen) {
                return $text;
            }
            return mb_substr($text, 0, $maxLen - 1, 'UTF-8') . '...';
        }
        return strlen($text) <= $maxLen ? $text : substr($text, 0, $maxLen - 3) . '...';
    }
}
