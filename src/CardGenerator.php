<?php
declare(strict_types=1);

namespace Bingo;

final class CardGenerator
{
    // Alfabeto sem caracteres visualmente ambíguos (sem 0, O, 1, I, L)
    private const CODE_ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    /**
     * Gera um conjunto de $count cartelas 5x5 totalmente distintas.
     *
     * @return array<int, array{card_number: int, card_code: string, grid: array<int, array<int, int|null>>, grid_json: string, grid_signature: string}>
     */
    public static function generateSet(int $count): array
    {
        if ($count < 1 || $count > 500) {
            throw new \InvalidArgumentException('A quantidade de cartelas deve estar entre 1 e 500.');
        }

        $cards = [];
        $usedSignatures = [];
        $usedCodes = [];

        for ($i = 1; $i <= $count; $i++) {
            $attempts = 0;
            do {
                $attempts++;
                if ($attempts > 100) {
                    throw new \RuntimeException('Não foi possível gerar cartelas únicas suficientes.');
                }
                $grid = self::generateGrid();
                $gridJson = json_encode($grid, JSON_THROW_ON_ERROR);
                $signature = hash('sha256', $gridJson);
            } while (isset($usedSignatures[$signature]));

            $usedSignatures[$signature] = true;

            do {
                $code = self::generateCardCode($i);
            } while (isset($usedCodes[$code]));
            $usedCodes[$code] = true;

            $cards[] = [
                'card_number' => $i,
                'card_code' => $code,
                'grid' => $grid,
                'grid_json' => $gridJson,
                'grid_signature' => $signature,
            ];
        }

        return $cards;
    }

    /**
     * @return array<int, array<int, int|null>>
     */
    public static function generateGrid(): array
    {
        $columns = [];
        foreach (BingoRules::COLUMNS as $colIndex => $meta) {
            $pool = range($meta['min'], $meta['max']);
            self::secureShuffle($pool);
            $needed = ($colIndex === 2) ? 4 : 5;
            $picked = array_slice($pool, 0, $needed);
            sort($picked, SORT_NUMERIC);

            if ($colIndex === 2) {
                $columns[$colIndex] = [
                    $picked[0],
                    $picked[1],
                    null, // Centro livre
                    $picked[2],
                    $picked[3],
                ];
            } else {
                $columns[$colIndex] = $picked;
            }
        }

        // Transpõe para [linha][coluna]
        $grid = [];
        for ($r = 0; $r < 5; $r++) {
            $row = [];
            for ($c = 0; $c < 5; $c++) {
                $row[] = $columns[$c][$r];
            }
            $grid[] = $row;
        }

        return $grid;
    }

    public static function normalizeCardCode(string $raw): string
    {
        $clean = strtoupper(trim($raw));
        $clean = preg_replace('/\s+/', '', $clean) ?? '';
        return $clean;
    }

    private static function generateCardCode(int $cardNumber): string
    {
        $alphabetLen = strlen(self::CODE_ALPHABET);
        $suffix = '';
        for ($i = 0; $i < 4; $i++) {
            $suffix .= self::CODE_ALPHABET[random_int(0, $alphabetLen - 1)];
        }
        return sprintf('%03d-%s', $cardNumber, $suffix);
    }

    /**
     * Embaralhamento Fisher-Yates com random_int (CSPRNG).
     *
     * @param array<int, int> $items
     */
    private static function secureShuffle(array &$items): void
    {
        $n = count($items);
        for ($i = $n - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            $tmp = $items[$i];
            $items[$i] = $items[$j];
            $items[$j] = $tmp;
        }
    }
}
