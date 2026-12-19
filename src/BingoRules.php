<?php
declare(strict_types=1);

namespace Bingo;

final class BingoRules
{
    public const MAX_BALLS = 75;
    public const MODE_QUINA = 'quina';
    public const MODE_FULL_CARD = 'full_card';

    /** @var array<int, array{letter: string, min: int, max: int}> */
    public const COLUMNS = [
        0 => ['letter' => 'B', 'min' => 1, 'max' => 15],
        1 => ['letter' => 'I', 'min' => 16, 'max' => 30],
        2 => ['letter' => 'N', 'min' => 31, 'max' => 45],
        3 => ['letter' => 'G', 'min' => 46, 'max' => 60],
        4 => ['letter' => 'O', 'min' => 61, 'max' => 75],
    ];

    public static function isValidMode(?string $mode): bool
    {
        return $mode === self::MODE_QUINA || $mode === self::MODE_FULL_CARD;
    }

    public static function modeLabel(?string $mode): string
    {
        if ($mode === self::MODE_QUINA) {
            return 'Quina';
        }
        if ($mode === self::MODE_FULL_CARD) {
            return 'Cartela cheia';
        }
        return 'Não definida';
    }

    public static function letterForBall(int $ballNumber): string
    {
        foreach (self::COLUMNS as $col) {
            if ($ballNumber >= $col['min'] && $ballNumber <= $col['max']) {
                return $col['letter'];
            }
        }
        throw new \InvalidArgumentException("Número de bola inválido: {$ballNumber}");
    }

    public static function formatBall(int $ballNumber): string
    {
        return sprintf('%s-%02d', self::letterForBall($ballNumber), $ballNumber);
    }

    /**
     * Avalia uma cartela 5x5 contra as bolas realmente sorteadas no servidor,
     * aplicando estritamente a modalidade escolhida para a rodada (Quina ou Cartela cheia).
     * O centro livre [2][2] sempre conta como marcado nos dois modos.
     *
     * @param array<int, array<int, int|null>> $grid Matriz 5x5; [2][2] é null (centro livre)
     * @param array<int, int> $drawnOrderByBall Mapa [ball_number => draw_order]
     * @param array{horizontal: bool, vertical: bool, diagonal: bool} $activeRules
     * @param string $gameMode 'quina' ou 'full_card'
     * @return array{
     *   game_mode: string,
     *   is_winner: bool,
     *   winning_draw_order: int|null,
     *   winning_ball_number: int|null,
     *   winning_ball_label: string|null,
     *   valid_winning_lines: array<int, array<string, mixed>>,
     *   inactive_completed_lines: array<int, array<string, mixed>>,
     *   marked_cells: array<int, array<int, bool>>,
     *   winning_cells: array<int, array<int, bool>>,
     *   marked_numbers_count: int,
     *   missing_numbers_count: int,
     *   total_numbers_count: int
     * }
     */
    public static function evaluateCard(
        array $grid,
        array $drawnOrderByBall,
        array $activeRules,
        string $gameMode = self::MODE_QUINA
    ): array {
        if (!self::isValidMode($gameMode)) {
            throw new \InvalidArgumentException("Modalidade inválida: {$gameMode}");
        }

        $ballByOrder = array_flip($drawnOrderByBall);

        // Matriz de células marcadas (centro livre [2][2] sempre conta como marcado nos dois modos)
        $markedCells = [];
        $winningCells = [];
        $markedNumbersCount = 0;
        $totalNumbersCount = 0;
        $maxOrderAll = 0;
        $allCells = [];

        for ($r = 0; $r < 5; $r++) {
            $markedCells[$r] = [];
            $winningCells[$r] = [];
            for ($c = 0; $c < 5; $c++) {
                $allCells[] = [$r, $c];
                $val = $grid[$r][$c] ?? null;
                $isFree = ($r === 2 && $c === 2 && $val === null);

                if ($isFree) {
                    $markedCells[$r][$c] = true;
                } else {
                    $totalNumbersCount++;
                    $isDrawn = is_int($val) && isset($drawnOrderByBall[$val]);
                    $markedCells[$r][$c] = $isDrawn;
                    if ($isDrawn) {
                        $markedNumbersCount++;
                        $ord = $drawnOrderByBall[$val];
                        if ($ord > $maxOrderAll) {
                            $maxOrderAll = $ord;
                        }
                    }
                }
                $winningCells[$r][$c] = false;
            }
        }

        $missingNumbersCount = $totalNumbersCount - $markedNumbersCount;

        // Lista de linhas/colunas/diagonais (usada no modo Quina e como informação auxiliar no modo Cartela cheia)
        $candidates = self::buildQuinaCandidates();
        $validWinningLines = [];
        $inactiveCompletedLines = [];

        if ($gameMode === self::MODE_FULL_CARD) {
            // No modo Cartela cheia, completar apenas linhas/colunas/diagonais NÃO conta como vitória
            foreach ($candidates as $line) {
                $lineEval = self::evaluateLineCandidate($line, $grid, $markedCells, $drawnOrderByBall, $ballByOrder);
                if ($lineEval !== null) {
                    $inactiveCompletedLines[] = $lineEval;
                }
            }

            if ($missingNumbersCount === 0 && $maxOrderAll > 0) {
                $completedBall = (int) $ballByOrder[$maxOrderAll];
                $validWinningLines[] = [
                    'type' => self::MODE_FULL_CARD,
                    'label' => 'Cartela cheia (todos os 24 números + centro livre)',
                    'cells' => $allCells,
                    'completed_at_order' => $maxOrderAll,
                    'completed_ball_number' => $completedBall,
                    'completed_ball_label' => self::formatBall($completedBall),
                ];

                for ($r = 0; $r < 5; $r++) {
                    for ($c = 0; $c < 5; $c++) {
                        $winningCells[$r][$c] = true;
                    }
                }
            }
        } else {
            // Modo Quina: verifica apenas as direções habilitadas pelo organizador
            foreach ($candidates as $line) {
                $lineEval = self::evaluateLineCandidate($line, $grid, $markedCells, $drawnOrderByBall, $ballByOrder);
                if ($lineEval === null) {
                    continue;
                }

                if (!empty($activeRules[$line['type']])) {
                    $validWinningLines[] = $lineEval;
                    foreach ($line['cells'] as [$r, $c]) {
                        $winningCells[$r][$c] = true;
                    }
                } else {
                    $inactiveCompletedLines[] = $lineEval;
                }
            }

            usort(
                $validWinningLines,
                static fn (array $a, array $b): int => $a['completed_at_order'] <=> $b['completed_at_order']
            );
        }

        $winningDrawOrder = null;
        $winningBallNumber = null;
        $winningBallLabel = null;

        if ($validWinningLines !== []) {
            $winningDrawOrder = (int) $validWinningLines[0]['completed_at_order'];
            $winningBallNumber = (int) $validWinningLines[0]['completed_ball_number'];
            $winningBallLabel = (string) $validWinningLines[0]['completed_ball_label'];
        }

        return [
            'game_mode' => $gameMode,
            'is_winner' => $validWinningLines !== [],
            'winning_draw_order' => $winningDrawOrder,
            'winning_ball_number' => $winningBallNumber,
            'winning_ball_label' => $winningBallLabel,
            'valid_winning_lines' => $validWinningLines,
            'inactive_completed_lines' => $inactiveCompletedLines,
            'marked_cells' => $markedCells,
            'winning_cells' => $winningCells,
            'marked_numbers_count' => $markedNumbersCount,
            'missing_numbers_count' => $missingNumbersCount,
            'total_numbers_count' => $totalNumbersCount,
        ];
    }

    /**
     * @param array{horizontal: bool, vertical: bool, diagonal: bool} $rules
     * @return string[]
     */
    public static function describeActiveRules(array $rules): array
    {
        $labels = [];
        if ($rules['horizontal']) {
            $labels[] = 'Horizontal';
        }
        if ($rules['vertical']) {
            $labels[] = 'Vertical';
        }
        if ($rules['diagonal']) {
            $labels[] = 'Diagonais';
        }
        return $labels;
    }

    /**
     * @param array{horizontal: bool, vertical: bool, diagonal: bool} $rules
     */
    public static function describeMode(?string $gameMode, array $rules): string
    {
        if ($gameMode === self::MODE_FULL_CARD) {
            return 'Cartela cheia (todos os números + centro livre)';
        }
        if ($gameMode === self::MODE_QUINA) {
            $dirs = self::describeActiveRules($rules);
            return $dirs !== [] ? ('Quina (' . implode(', ', $dirs) . ')') : 'Quina';
        }
        return 'A definir antes do 1º sorteio';
    }

    /**
     * Constrói as 12 linhas de Quina: 5 horizontais, 5 verticais e as 2 diagonais principais.
     *
     * @return array<int, array{type: string, label: string, cells: array<int, array{0: int, 1: int}>}>
     */
    private static function buildQuinaCandidates(): array
    {
        $candidates = [];

        for ($r = 0; $r < 5; $r++) {
            $cells = [];
            for ($c = 0; $c < 5; $c++) {
                $cells[] = [$r, $c];
            }
            $candidates[] = [
                'type' => 'horizontal',
                'label' => 'Linha ' . ($r + 1) . ' (horizontal)',
                'cells' => $cells,
            ];
        }

        for ($c = 0; $c < 5; $c++) {
            $cells = [];
            for ($r = 0; $r < 5; $r++) {
                $cells[] = [$r, $c];
            }
            $candidates[] = [
                'type' => 'vertical',
                'label' => 'Coluna ' . self::COLUMNS[$c]['letter'] . ' (vertical)',
                'cells' => $cells,
            ];
        }

        $candidates[] = [
            'type' => 'diagonal',
            'label' => 'Diagonal principal (↖↘)',
            'cells' => [[0, 0], [1, 1], [2, 2], [3, 3], [4, 4]],
        ];

        $candidates[] = [
            'type' => 'diagonal',
            'label' => 'Diagonal secundária (↗↙)',
            'cells' => [[0, 4], [1, 3], [2, 2], [3, 1], [4, 0]],
        ];

        return $candidates;
    }

    /**
     * @param array{type: string, label: string, cells: array<int, array{0: int, 1: int}>} $line
     * @param array<int, array<int, int|null>> $grid
     * @param array<int, array<int, bool>> $markedCells
     * @param array<int, int> $drawnOrderByBall
     * @param array<int, int> $ballByOrder
     * @return array<string, mixed>|null
     */
    private static function evaluateLineCandidate(
        array $line,
        array $grid,
        array $markedCells,
        array $drawnOrderByBall,
        array $ballByOrder
    ): ?array {
        $maxOrder = 0;
        foreach ($line['cells'] as [$r, $c]) {
            if (!$markedCells[$r][$c]) {
                return null;
            }
            $val = $grid[$r][$c] ?? null;
            if (is_int($val)) {
                $order = $drawnOrderByBall[$val];
                if ($order > $maxOrder) {
                    $maxOrder = $order;
                }
            }
        }

        if ($maxOrder <= 0) {
            return null;
        }

        $completedBall = (int) $ballByOrder[$maxOrder];
        return [
            'type' => $line['type'],
            'label' => $line['label'],
            'cells' => $line['cells'],
            'completed_at_order' => $maxOrder,
            'completed_ball_number' => $completedBall,
            'completed_ball_label' => self::formatBall($completedBall),
        ];
    }
}
