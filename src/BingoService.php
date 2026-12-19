<?php
declare(strict_types=1);

namespace Bingo;

use PDO;

final class BingoService
{
    public const MAX_PRIZES = 20;

    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::connection();
    }

    /**
     * Cria uma nova sala independente (com 1 ou múltiplos prêmios configurados, ou modo legado).
     *
     * @param array{horizontal?: bool, vertical?: bool, diagonal?: bool} $rules
     * @param array<int, array<string, mixed>> $prizes
     * @return array{room_id: int, public_code: string, access_key: string, state: array<string, mixed>}
     */
    public function createRoom(string $title, array $rules = [], ?string $gameMode = null, array $prizes = []): array
    {
        $cleanTitle = $this->sanitizeTitle($title);
        $normalizedPrizes = [];

        if ($prizes !== []) {
            $normalizedPrizes = $this->validatePrizesList($prizes);
            $first = $normalizedPrizes[0];
            $roomGameMode = $first['game_mode'];
            $normalizedRules = $first['rules'];
            $totalPrizes = count($normalizedPrizes);
        } elseif ($gameMode !== null) {
            $roomGameMode = $this->validateGameMode($gameMode);
            $normalizedRules = $roomGameMode === BingoRules::MODE_QUINA
                ? $this->validateRules($rules)
                : $this->normalizeRulesAllowEmpty($rules);
            $normalizedPrizes = [[
                'prize_order' => 1,
                'description' => '1º prêmio',
                'game_mode' => $roomGameMode,
                'rules' => $normalizedRules,
            ]];
            $totalPrizes = 1;
        } else {
            $roomGameMode = null;
            $normalizedRules = $rules !== []
                ? $this->normalizeRulesAllowEmpty($rules)
                : ['horizontal' => true, 'vertical' => true, 'diagonal' => true];
            $totalPrizes = 1;
        }

        $publicCode = Security::generatePublicCode();
        $secret = Security::generateOrganizerSecret();
        $tokenHash = Security::hashOrganizerSecret($secret);

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO rooms (public_code, title, organizer_token_hash, status, game_mode, rule_horizontal, rule_vertical, rule_diagonal, current_prize_order, total_prizes)
                 VALUES (:public_code, :title, :token_hash, :status, :game_mode, :rh, :rv, :rd, 1, :total_prizes)'
            );
            $stmt->execute([
                ':public_code' => $publicCode,
                ':title' => $cleanTitle,
                ':token_hash' => $tokenHash,
                ':status' => 'setup',
                ':game_mode' => $roomGameMode,
                ':rh' => $normalizedRules['horizontal'] ? 1 : 0,
                ':rv' => $normalizedRules['vertical'] ? 1 : 0,
                ':rd' => $normalizedRules['diagonal'] ? 1 : 0,
                ':total_prizes' => $totalPrizes,
            ]);

            $roomId = (int) $this->pdo->lastInsertId();

            if ($normalizedPrizes !== []) {
                $this->insertRoomPrizes($roomId, $normalizedPrizes);
            }

            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return [
            'room_id' => $roomId,
            'public_code' => $publicCode,
            'access_key' => Security::formatAccessKey($publicCode, $secret),
            'state' => $this->getOrganizerRoomState($roomId, $publicCode),
        ];
    }

    /**
     * Valida a chave privada (<public_code>.<secret>) comparando apenas o hash no banco.
     *
     * @return array{room_id: int, public_code: string}
     */
    public function authenticateByAccessKey(string $rawKey): array
    {
        $parsed = Security::parseAccessKey($rawKey);
        if ($parsed === null) {
            throw new BingoException(
                'Formato de chave privada inválido. Cole o código ou link completo gerado na criação da sala.',
                401,
                'INVALID_ACCESS_KEY'
            );
        }

        $stmt = $this->pdo->prepare(
            'SELECT id, public_code, organizer_token_hash FROM rooms WHERE public_code = :public_code LIMIT 1'
        );
        $stmt->execute([':public_code' => $parsed['public_code']]);
        $row = $stmt->fetch();

        if (!$row || !Security::verifyOrganizerSecret($parsed['secret'], (string) $row['organizer_token_hash'])) {
            throw new BingoException(
                'Acesso privado inválido ou sala não encontrada.',
                401,
                'UNAUTHORIZED'
            );
        }

        return [
            'room_id' => (int) $row['id'],
            'public_code' => (string) $row['public_code'],
        ];
    }

    /**
     * Retorna o estado completo da sala (incluindo todos os prêmios) para o organizador autenticado.
     *
     * @return array<string, mixed>
     */
    public function getOrganizerRoomState(int $roomId, string $publicCode, ?string $checkRequestId = null): array
    {
        $room = $this->fetchRoomScoped($roomId, $publicCode);
        $prizes = $this->fetchRoomPrizes($roomId, $room);
        $allDrawnBalls = $this->fetchAllDrawnBalls($roomId);
        $allVerifications = $this->fetchAllVerifications($roomId);
        $cardsSummary = $this->fetchCardCodes($roomId);

        $state = $this->buildRoomPayload($room, $prizes, $allDrawnBalls, $allVerifications, true, $cardsSummary);

        if ($checkRequestId !== null && $checkRequestId !== '') {
            $foundBall = null;
            foreach ($allDrawnBalls as $b) {
                if ($b['request_id'] === $checkRequestId) {
                    $foundBall = [
                        'prize_order' => $b['prize_order'],
                        'draw_order' => $b['draw_order'],
                        'ball_number' => $b['ball_number'],
                        'ball_label' => $b['ball_label'],
                        'drawn_at' => $b['drawn_at'],
                    ];
                    break;
                }
            }
            $state['request_check'] = [
                'request_id' => $checkRequestId,
                'found' => $foundBall !== null,
                'ball' => $foundBall,
            ];
        }

        return $state;
    }

    /**
     * Retorna apenas dados públicos (somente leitura) para o painel dos jogadores.
     *
     * @return array<string, mixed>
     */
    public function getPublicRoomState(string $publicCode): array
    {
        if (!Security::isValidPublicCode($publicCode)) {
            throw new BingoException('Código público da sala inválido.', 404, 'ROOM_NOT_FOUND');
        }

        $stmt = $this->pdo->prepare('SELECT * FROM rooms WHERE public_code = :public_code LIMIT 1');
        $stmt->execute([':public_code' => $publicCode]);
        $room = $stmt->fetch();

        if (!$room) {
            throw new BingoException('Sala não encontrada.', 404, 'ROOM_NOT_FOUND');
        }

        $roomId = (int) $room['id'];
        $prizes = $this->fetchRoomPrizes($roomId, $room);
        $allDrawnBalls = $this->fetchAllDrawnBalls($roomId);
        $allVerifications = $this->fetchAllVerifications($roomId);

        return $this->buildRoomPayload($room, $prizes, $allDrawnBalls, $allVerifications, false, []);
    }

    /**
     * Confirma ou atualiza a modalidade/prêmios e título SOMENTE antes da primeira bola.
     *
     * @param array{horizontal?: bool, vertical?: bool, diagonal?: bool} $rules
     * @param array<int, array<string, mixed>>|null $prizes
     * @return array<string, mixed>
     */
    public function updateRules(
        int $roomId,
        string $publicCode,
        array $rules,
        ?string $title = null,
        ?string $gameMode = null,
        ?array $prizes = null
    ): array {
        $cleanTitle = $title !== null ? $this->sanitizeTitle($title) : null;

        if ($prizes !== null && $prizes !== []) {
            $normalizedPrizes = $this->validatePrizesList($prizes);
            $first = $normalizedPrizes[0];
            $validatedMode = $first['game_mode'];
            $normalizedRules = $first['rules'];
            $totalPrizes = count($normalizedPrizes);
        } else {
            $validatedMode = $this->validateGameMode($gameMode);
            $normalizedRules = $validatedMode === BingoRules::MODE_QUINA
                ? $this->validateRules($rules)
                : $this->normalizeRulesAllowEmpty($rules);
            $normalizedPrizes = [[
                'prize_order' => 1,
                'description' => '1º prêmio',
                'game_mode' => $validatedMode,
                'rules' => $normalizedRules,
            ]];
            $totalPrizes = 1;
        }

        $this->pdo->beginTransaction();
        try {
            $room = $this->lockRoomScoped($roomId, $publicCode);

            if ($room['status'] !== 'setup' || (int) $room['draw_count'] > 0 || $this->hasAnyBallDrawn($roomId)) {
                $this->pdo->rollBack();
                throw new BingoException(
                    'Não é possível alterar a modalidade ou as regras depois que a primeira bola foi sorteada.',
                    409,
                    'RULES_LOCKED',
                    ['state' => $this->getOrganizerRoomState($roomId, $publicCode)]
                );
            }

            $del = $this->pdo->prepare('DELETE FROM room_prizes WHERE room_id = :room_id');
            $del->execute([':room_id' => $roomId]);
            $this->insertRoomPrizes($roomId, $normalizedPrizes);

            if ($cleanTitle !== null) {
                $stmt = $this->pdo->prepare(
                    'UPDATE rooms
                     SET title = :title, game_mode = :game_mode, rule_horizontal = :rh, rule_vertical = :rv, rule_diagonal = :rd,
                         current_prize_order = 1, total_prizes = :total_prizes, updated_at = NOW()
                     WHERE id = :id AND public_code = :public_code'
                );
                $stmt->execute([
                    ':title' => $cleanTitle,
                    ':game_mode' => $validatedMode,
                    ':rh' => $normalizedRules['horizontal'] ? 1 : 0,
                    ':rv' => $normalizedRules['vertical'] ? 1 : 0,
                    ':rd' => $normalizedRules['diagonal'] ? 1 : 0,
                    ':total_prizes' => $totalPrizes,
                    ':id' => $roomId,
                    ':public_code' => $publicCode,
                ]);
            } else {
                $stmt = $this->pdo->prepare(
                    'UPDATE rooms
                     SET game_mode = :game_mode, rule_horizontal = :rh, rule_vertical = :rv, rule_diagonal = :rd,
                         current_prize_order = 1, total_prizes = :total_prizes, updated_at = NOW()
                     WHERE id = :id AND public_code = :public_code'
                );
                $stmt->execute([
                    ':game_mode' => $validatedMode,
                    ':rh' => $normalizedRules['horizontal'] ? 1 : 0,
                    ':rv' => $normalizedRules['vertical'] ? 1 : 0,
                    ':rd' => $normalizedRules['diagonal'] ? 1 : 0,
                    ':total_prizes' => $totalPrizes,
                    ':id' => $roomId,
                    ':public_code' => $publicCode,
                ]);
            }

            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $this->getOrganizerRoomState($roomId, $publicCode);
    }

    /**
     * Gera e registra cartelas únicas no banco antes de disponibilizar o PDF.
     * Proibido alterar cartelas depois da primeira bola.
     *
     * @return array<string, mixed>
     */
    public function generateCards(int $roomId, string $publicCode, int $quantity, bool $replaceExisting = false): array
    {
        $maxCards = (int) (Bootstrap::config()['app']['max_cards_per_room'] ?? 200);
        if ($quantity < 1 || $quantity > $maxCards) {
            throw new BingoException(
                "Escolha entre 1 e {$maxCards} cartelas por bingo.",
                422,
                'INVALID_CARD_QUANTITY'
            );
        }

        $this->pdo->beginTransaction();
        try {
            $room = $this->lockRoomScoped($roomId, $publicCode);

            if ($room['status'] !== 'setup' || (int) $room['draw_count'] > 0 || $this->hasAnyBallDrawn($roomId)) {
                $this->pdo->rollBack();
                throw new BingoException(
                    'Não é possível gerar ou alterar cartelas depois que a primeira bola foi sorteada.',
                    409,
                    'CARDS_LOCKED',
                    ['state' => $this->getOrganizerRoomState($roomId, $publicCode)]
                );
            }

            if ((int) $room['cards_count'] > 0 && !$replaceExisting) {
                $this->pdo->rollBack();
                throw new BingoException(
                    'As cartelas deste bingo já foram geradas e salvas. Baixe novamente o mesmo PDF ou confirme a substituição antes da primeira bola.',
                    409,
                    'CARDS_ALREADY_EXIST',
                    ['state' => $this->getOrganizerRoomState($roomId, $publicCode)]
                );
            }

            if ((int) $room['cards_count'] > 0 && $replaceExisting) {
                $del = $this->pdo->prepare('DELETE FROM cards WHERE room_id = :room_id');
                $del->execute([':room_id' => $roomId]);
            }

            $cards = CardGenerator::generateSet($quantity);

            $insert = $this->pdo->prepare(
                'INSERT INTO cards (room_id, card_number, card_code, grid_json, grid_signature)
                 VALUES (:room_id, :card_number, :card_code, :grid_json, :grid_signature)'
            );

            foreach ($cards as $card) {
                $insert->execute([
                    ':room_id' => $roomId,
                    ':card_number' => $card['card_number'],
                    ':card_code' => $card['card_code'],
                    ':grid_json' => $card['grid_json'],
                    ':grid_signature' => $card['grid_signature'],
                ]);
            }

            $upd = $this->pdo->prepare(
                'UPDATE rooms SET cards_count = :cnt, cards_generated_at = NOW(), updated_at = NOW() WHERE id = :id'
            );
            $upd->execute([
                ':cnt' => $quantity,
                ':id' => $roomId,
            ]);

            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $this->getOrganizerRoomState($roomId, $publicCode);
    }

    /**
     * Sorteia uma nova bola para o prêmio ativo com transação, bloqueio FOR UPDATE na sala,
     * idempotência por request_id (sem FOR UPDATE em drawn_balls para evitar deadlock 1213)
     * e validação de estado esperado (expected_draw_count e expected_prize_order).
     *
     * @return array{idempotent_replay: bool, drawn_ball: array<string, mixed>, state: array<string, mixed>}
     */
    public function drawBall(
        int $roomId,
        string $publicCode,
        int $expectedDrawCount,
        string $requestId,
        ?int $expectedPrizeOrder = null
    ): array {
        $requestId = trim($requestId);
        if (!preg_match('/^[A-Za-z0-9_-]{8,64}$/', $requestId)) {
            throw new BingoException(
                'Identificador de pedido (request_id) ausente ou inválido.',
                422,
                'INVALID_REQUEST_ID'
            );
        }

        if ($expectedDrawCount < 0 || $expectedDrawCount > BingoRules::MAX_BALLS) {
            throw new BingoException(
                'Estado esperado do sorteio inválido.',
                422,
                'INVALID_EXPECTED_COUNT'
            );
        }

        $idempotentReplay = false;
        $drawnBallPayload = [];

        $this->pdo->beginTransaction();
        try {
            $room = $this->lockRoomScoped($roomId, $publicCode);

            // 1) Verifica idempotência pelo request_id sem FOR UPDATE (evita gap lock entre salas)
            $reqStmt = $this->pdo->prepare(
                'SELECT prize_order, draw_order, ball_number, request_id, drawn_at
                 FROM drawn_balls
                 WHERE room_id = :room_id AND request_id = :request_id
                 LIMIT 1'
            );
            $reqStmt->execute([
                ':room_id' => $roomId,
                ':request_id' => $requestId,
            ]);
            $existing = $reqStmt->fetch();

            if ($existing) {
                $this->pdo->commit();
                $idempotentReplay = true;
                $ballNum = (int) $existing['ball_number'];
                $drawnBallPayload = [
                    'prize_order' => (int) $existing['prize_order'],
                    'draw_order' => (int) $existing['draw_order'],
                    'ball_number' => $ballNum,
                    'letter' => BingoRules::letterForBall($ballNum),
                    'ball_label' => BingoRules::formatBall($ballNum),
                    'request_id' => (string) $existing['request_id'],
                    'drawn_at' => (string) $existing['drawn_at'],
                ];

                return [
                    'idempotent_replay' => $idempotentReplay,
                    'drawn_ball' => $drawnBallPayload,
                    'state' => $this->getOrganizerRoomState($roomId, $publicCode),
                ];
            }

            // 2) Rejeita se o bingo já estiver encerrado
            if ($room['status'] === 'finished') {
                $this->pdo->rollBack();
                throw new BingoException(
                    'Este bingo já foi encerrado. Não é possível sortear novas bolas.',
                    409,
                    'ROOM_FINISHED',
                    ['state' => $this->getOrganizerRoomState($roomId, $publicCode)]
                );
            }

            $currentPrizeOrder = max(1, (int) ($room['current_prize_order'] ?? 1));
            $currentDrawCount = (int) $room['draw_count'];

            // 2a) Verifica se o prêmio esperado coincide com o prêmio ativo no servidor
            if ($expectedPrizeOrder !== null && $expectedPrizeOrder !== $currentPrizeOrder) {
                $this->pdo->rollBack();
                throw new BingoException(
                    'O bingo já avançou para outro prêmio em outra aba. A tela foi sincronizada.',
                    409,
                    'STALE_STATE',
                    ['state' => $this->getOrganizerRoomState($roomId, $publicCode)]
                );
            }

            // 2b) Bloqueia o primeiro sorteio até o organizador confirmar a modalidade
            $gameMode = isset($room['game_mode']) ? (string) $room['game_mode'] : '';
            if (!BingoRules::isValidMode($gameMode)) {
                $this->pdo->rollBack();
                throw new BingoException(
                    'Escolha e confirme a modalidade da rodada (Quina ou Cartela cheia) antes de sortear a primeira bola.',
                    409,
                    'GAME_MODE_REQUIRED',
                    ['state' => $this->getOrganizerRoomState($roomId, $publicCode)]
                );
            }

            // 2c) Impede o primeiro sorteio sem cartelas (não aplica a rodadas que já começaram)
            if ($currentPrizeOrder === 1 && $currentDrawCount === 0 && $room['status'] === 'setup' && (int) $room['cards_count'] < 1) {
                $this->pdo->rollBack();
                throw new BingoException(
                    'Gere pelo menos uma cartela antes de sortear.',
                    409,
                    'CARDS_REQUIRED',
                    ['state' => $this->getOrganizerRoomState($roomId, $publicCode)]
                );
            }

            // 3) Rejeita pedido baseado em estado desatualizado
            if ($currentDrawCount !== $expectedDrawCount) {
                $this->pdo->rollBack();
                throw new BingoException(
                    'O estado da sala foi atualizado em outra aba ou pedido anterior. A tela foi sincronizada sem avançar duas bolas.',
                    409,
                    'STALE_STATE',
                    [
                        'expected_draw_count' => $expectedDrawCount,
                        'server_draw_count' => $currentDrawCount,
                        'state' => $this->getOrganizerRoomState($roomId, $publicCode),
                    ]
                );
            }

            // 4) Rejeita se todas as 75 bolas já saíram neste prêmio
            if ($currentDrawCount >= BingoRules::MAX_BALLS) {
                $this->pdo->rollBack();
                throw new BingoException(
                    'Todas as 75 bolas já foram sorteadas neste prêmio.',
                    409,
                    'ALL_BALLS_DRAWN',
                    ['state' => $this->getOrganizerRoomState($roomId, $publicCode)]
                );
            }

            // 5) Calcula bolas restantes no prêmio atual
            $drawnStmt = $this->pdo->prepare(
                'SELECT ball_number FROM drawn_balls WHERE room_id = :room_id AND prize_order = :prize_order'
            );
            $drawnStmt->execute([
                ':room_id' => $roomId,
                ':prize_order' => $currentPrizeOrder,
            ]);
            $used = [];
            foreach ($drawnStmt->fetchAll() as $row) {
                $used[(int) $row['ball_number']] = true;
            }

            $remaining = [];
            for ($n = 1; $n <= BingoRules::MAX_BALLS; $n++) {
                if (!isset($used[$n])) {
                    $remaining[] = $n;
                }
            }

            if ($remaining === []) {
                $this->pdo->rollBack();
                throw new BingoException(
                    'Não há mais bolas disponíveis para sortear neste prêmio.',
                    409,
                    'ALL_BALLS_DRAWN',
                    ['state' => $this->getOrganizerRoomState($roomId, $publicCode)]
                );
            }

            $pickedBall = $remaining[random_int(0, count($remaining) - 1)];
            $newOrder = $currentDrawCount + 1;

            // 6) Grava no banco e confirma transação ANTES de devolver ao navegador
            $insStmt = $this->pdo->prepare(
                'INSERT INTO drawn_balls (room_id, prize_order, draw_order, ball_number, request_id, drawn_at)
                 VALUES (:room_id, :prize_order, :draw_order, :ball_number, :request_id, NOW())'
            );
            $insStmt->execute([
                ':room_id' => $roomId,
                ':prize_order' => $currentPrizeOrder,
                ':draw_order' => $newOrder,
                ':ball_number' => $pickedBall,
                ':request_id' => $requestId,
            ]);

            $updPrize = $this->pdo->prepare(
                "UPDATE room_prizes
                 SET draw_count = :draw_count,
                     status = 'running',
                     started_at = COALESCE(started_at, NOW())
                 WHERE room_id = :room_id AND prize_order = :prize_order"
            );
            $updPrize->execute([
                ':draw_count' => $newOrder,
                ':room_id' => $roomId,
                ':prize_order' => $currentPrizeOrder,
            ]);

            $updStmt = $this->pdo->prepare(
                "UPDATE rooms
                 SET draw_count = :draw_count,
                     status = 'running',
                     started_at = COALESCE(started_at, NOW()),
                     updated_at = NOW()
                 WHERE id = :id"
            );
            $updStmt->execute([
                ':draw_count' => $newOrder,
                ':id' => $roomId,
            ]);

            $this->pdo->commit();

            $drawnBallPayload = [
                'prize_order' => $currentPrizeOrder,
                'draw_order' => $newOrder,
                'ball_number' => $pickedBall,
                'letter' => BingoRules::letterForBall($pickedBall),
                'ball_label' => BingoRules::formatBall($pickedBall),
                'request_id' => $requestId,
                'drawn_at' => date('Y-m-d H:i:s'),
            ];
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return [
            'idempotent_replay' => $idempotentReplay,
            'drawn_ball' => $drawnBallPayload,
            'state' => $this->getOrganizerRoomState($roomId, $publicCode),
        ];
    }

    /**
     * Avança para o próximo prêmio configurado, encerrando o prêmio atual sem apagar
     * seus sorteios nem ganhadores e reiniciando apenas o quadro (0 bolas) para o novo prêmio.
     *
     * @return array<string, mixed>
     */
    public function nextPrize(int $roomId, string $publicCode, int $expectedPrizeOrder): array
    {
        $this->pdo->beginTransaction();
        try {
            $room = $this->lockRoomScoped($roomId, $publicCode);

            if ($room['status'] === 'finished') {
                $this->pdo->rollBack();
                throw new BingoException(
                    'Este bingo já foi encerrado.',
                    409,
                    'ROOM_FINISHED',
                    ['state' => $this->getOrganizerRoomState($roomId, $publicCode)]
                );
            }

            $currentOrder = max(1, (int) ($room['current_prize_order'] ?? 1));
            $totalPrizes = max(1, (int) ($room['total_prizes'] ?? 1));

            if ($currentOrder !== $expectedPrizeOrder) {
                $this->pdo->rollBack();
                throw new BingoException(
                    'O bingo já avançou para outro prêmio em outra aba. A tela foi sincronizada.',
                    409,
                    'STALE_STATE',
                    ['state' => $this->getOrganizerRoomState($roomId, $publicCode)]
                );
            }

            if ($currentOrder >= $totalPrizes) {
                $this->pdo->rollBack();
                throw new BingoException(
                    'Este já é o último prêmio configurado. Use "Encerrar bingo" para finalizar.',
                    409,
                    'NO_NEXT_PRIZE',
                    ['state' => $this->getOrganizerRoomState($roomId, $publicCode)]
                );
            }

            $nextOrder = $currentOrder + 1;
            $nextStmt = $this->pdo->prepare(
                'SELECT * FROM room_prizes WHERE room_id = :room_id AND prize_order = :prize_order LIMIT 1'
            );
            $nextStmt->execute([
                ':room_id' => $roomId,
                ':prize_order' => $nextOrder,
            ]);
            $nextPrize = $nextStmt->fetch();

            if (!$nextPrize) {
                $this->pdo->rollBack();
                throw new BingoException(
                    'Próximo prêmio não encontrado na configuração desta sala.',
                    404,
                    'PRIZE_NOT_FOUND'
                );
            }

            // Encerra o prêmio atual preservando todas as bolas e vencedores gravados
            $finCur = $this->pdo->prepare(
                "UPDATE room_prizes
                 SET status = 'finished', finished_at = COALESCE(finished_at, NOW())
                 WHERE room_id = :room_id AND prize_order = :prize_order"
            );
            $finCur->execute([
                ':room_id' => $roomId,
                ':prize_order' => $currentOrder,
            ]);

            // Ativa o próximo prêmio com quadro zerado (draw_count = 0), mantendo a sala em andamento (cartelas travadas)
            $updRoom = $this->pdo->prepare(
                "UPDATE rooms
                 SET current_prize_order = :next_order,
                     game_mode = :game_mode,
                     rule_horizontal = :rh,
                     rule_vertical = :rv,
                     rule_diagonal = :rd,
                     draw_count = 0,
                     status = 'running',
                     started_at = COALESCE(started_at, NOW()),
                     updated_at = NOW()
                 WHERE id = :id"
            );
            $updRoom->execute([
                ':next_order' => $nextOrder,
                ':game_mode' => (string) $nextPrize['game_mode'],
                ':rh' => (int) $nextPrize['rule_horizontal'],
                ':rv' => (int) $nextPrize['rule_vertical'],
                ':rd' => (int) $nextPrize['rule_diagonal'],
                ':id' => $roomId,
            ]);

            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $this->getOrganizerRoomState($roomId, $publicCode);
    }

    /**
     * Confere uma cartela pelo código impresso contra as bolas do PRÊMIO ATUAL.
     * Registra empate se duas ou mais cartelas completarem na mesma bola.
     * NÃO encerra automaticamente a rodada.
     *
     * @return array<string, mixed>
     */
    public function checkCard(int $roomId, string $publicCode, string $rawCardCode): array
    {
        $cardCode = CardGenerator::normalizeCardCode($rawCardCode);
        if ($cardCode === '' || strlen($cardCode) > 32) {
            throw new BingoException(
                'Informe o código impresso na cartela (ex.: 001-K7M4).',
                422,
                'INVALID_CARD_CODE'
            );
        }

        $this->pdo->beginTransaction();
        try {
            $room = $this->lockRoomScoped($roomId, $publicCode);
            $currentPrizeOrder = max(1, (int) ($room['current_prize_order'] ?? 1));

            $cardStmt = $this->pdo->prepare(
                'SELECT id, card_number, card_code, grid_json
                 FROM cards
                 WHERE room_id = :room_id AND card_code = :card_code
                 LIMIT 1'
            );
            $cardStmt->execute([
                ':room_id' => $roomId,
                ':card_code' => $cardCode,
            ]);
            $card = $cardStmt->fetch();

            if (!$card) {
                $this->pdo->rollBack();
                throw new BingoException(
                    "Cartela \"{$cardCode}\" não encontrada nesta sala. Verifique o código impresso.",
                    404,
                    'CARD_NOT_FOUND'
                );
            }

            $gameMode = isset($room['game_mode']) ? (string) $room['game_mode'] : '';
            if (!BingoRules::isValidMode($gameMode)) {
                $this->pdo->rollBack();
                throw new BingoException(
                    'Defina e confirme a modalidade da rodada (Quina ou Cartela cheia) antes de conferir cartelas.',
                    409,
                    'GAME_MODE_REQUIRED'
                );
            }

            $drawnBalls = $this->fetchDrawnBallsForPrize($roomId, $currentPrizeOrder);
            $drawnOrderByBall = [];
            foreach ($drawnBalls as $b) {
                $drawnOrderByBall[(int) $b['ball_number']] = (int) $b['draw_order'];
            }

            /** @var array<int, array<int, int|null>> $grid */
            $grid = json_decode((string) $card['grid_json'], true, 512, JSON_THROW_ON_ERROR);
            $activeRules = [
                'horizontal' => (bool) $room['rule_horizontal'],
                'vertical' => (bool) $room['rule_vertical'],
                'diagonal' => (bool) $room['rule_diagonal'],
            ];

            $evaluation = BingoRules::evaluateCard($grid, $drawnOrderByBall, $activeRules, $gameMode);

            $isTie = false;
            $tiedCards = [];

            if ($evaluation['is_winner']) {
                $cardId = (int) $card['id'];
                $winOrder = (int) $evaluation['winning_draw_order'];
                $winBall = (int) $evaluation['winning_ball_number'];
                $linesJson = json_encode($evaluation['valid_winning_lines'], JSON_THROW_ON_ERROR);

                $othersStmt = $this->pdo->prepare(
                    'SELECT id, card_code
                     FROM card_verifications
                     WHERE room_id = :room_id AND prize_order = :prize_order AND winning_draw_order = :win_order AND card_id <> :card_id'
                );
                $othersStmt->execute([
                    ':room_id' => $roomId,
                    ':prize_order' => $currentPrizeOrder,
                    ':win_order' => $winOrder,
                    ':card_id' => $cardId,
                ]);
                $sameBallOthers = $othersStmt->fetchAll();
                $isTie = count($sameBallOthers) > 0;

                $selfStmt = $this->pdo->prepare(
                    'SELECT id, is_tie FROM card_verifications WHERE room_id = :room_id AND prize_order = :prize_order AND card_id = :card_id LIMIT 1'
                );
                $selfStmt->execute([
                    ':room_id' => $roomId,
                    ':prize_order' => $currentPrizeOrder,
                    ':card_id' => $cardId,
                ]);
                $existingSelf = $selfStmt->fetch();

                if ($existingSelf) {
                    $finalTie = ($isTie || (bool) $existingSelf['is_tie']) ? 1 : 0;
                    $updSelf = $this->pdo->prepare(
                        'UPDATE card_verifications
                         SET checked_at_draw_order = :checked_at,
                             winning_lines_json = :lines_json,
                             is_tie = :is_tie
                         WHERE id = :id'
                    );
                    $updSelf->execute([
                        ':checked_at' => (int) $room['draw_count'],
                        ':lines_json' => $linesJson,
                        ':is_tie' => $finalTie,
                        ':id' => (int) $existingSelf['id'],
                    ]);
                    $isTie = (bool) $finalTie;
                } else {
                    $insVerif = $this->pdo->prepare(
                        'INSERT INTO card_verifications
                         (room_id, prize_order, card_id, card_code, checked_at_draw_order, winning_draw_order, winning_ball_number, winning_lines_json, is_tie)
                         VALUES (:room_id, :prize_order, :card_id, :card_code, :checked_at, :win_order, :win_ball, :lines_json, :is_tie)'
                    );
                    $insVerif->execute([
                        ':room_id' => $roomId,
                        ':prize_order' => $currentPrizeOrder,
                        ':card_id' => $cardId,
                        ':card_code' => (string) $card['card_code'],
                        ':checked_at' => (int) $room['draw_count'],
                        ':win_order' => $winOrder,
                        ':win_ball' => $winBall,
                        ':lines_json' => $linesJson,
                        ':is_tie' => $isTie ? 1 : 0,
                    ]);
                }

                if ($isTie) {
                    $markTieStmt = $this->pdo->prepare(
                        'UPDATE card_verifications
                         SET is_tie = 1
                         WHERE room_id = :room_id AND prize_order = :prize_order AND winning_draw_order = :win_order'
                    );
                    $markTieStmt->execute([
                        ':room_id' => $roomId,
                        ':prize_order' => $currentPrizeOrder,
                        ':win_order' => $winOrder,
                    ]);

                    $allTiedStmt = $this->pdo->prepare(
                        'SELECT card_code FROM card_verifications
                         WHERE room_id = :room_id AND prize_order = :prize_order AND winning_draw_order = :win_order
                         ORDER BY verified_at ASC, id ASC'
                    );
                    $allTiedStmt->execute([
                        ':room_id' => $roomId,
                        ':prize_order' => $currentPrizeOrder,
                        ':win_order' => $winOrder,
                    ]);
                    $tiedCards = array_map(
                        static fn (array $r): string => (string) $r['card_code'],
                        $allTiedStmt->fetchAll()
                    );
                }
            }

            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return [
            'card' => [
                'card_number' => (int) $card['card_number'],
                'card_code' => (string) $card['card_code'],
                'grid' => $grid,
            ],
            'evaluation' => $evaluation,
            'is_tie' => $isTie,
            'tied_cards' => $tiedCards,
            'state' => $this->getOrganizerRoomState($roomId, $publicCode),
        ];
    }

    /**
     * Encerra o bingo manualmente pelo organizador.
     *
     * @return array<string, mixed>
     */
    public function finishRoom(int $roomId, string $publicCode): array
    {
        $this->pdo->beginTransaction();
        try {
            $room = $this->lockRoomScoped($roomId, $publicCode);
            $currentPrizeOrder = max(1, (int) ($room['current_prize_order'] ?? 1));

            if ($room['status'] !== 'finished') {
                $updPrize = $this->pdo->prepare(
                    "UPDATE room_prizes
                     SET status = 'finished', finished_at = COALESCE(finished_at, NOW())
                     WHERE room_id = :room_id AND prize_order = :prize_order"
                );
                $updPrize->execute([
                    ':room_id' => $roomId,
                    ':prize_order' => $currentPrizeOrder,
                ]);

                $stmt = $this->pdo->prepare(
                    "UPDATE rooms SET status = 'finished', finished_at = NOW(), updated_at = NOW() WHERE id = :id"
                );
                $stmt->execute([':id' => $roomId]);
            }
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $this->getOrganizerRoomState($roomId, $publicCode);
    }

    /**
     * Busca todas as cartelas registradas no banco para geração/reimpressão do PDF.
     * Nunca inclui segredos do organizador.
     *
     * @return array{room: array<string, mixed>, cards: array<int, array<string, mixed>>}
     */
    public function getCardsForPdf(int $roomId, string $publicCode): array
    {
        $room = $this->fetchRoomScoped($roomId, $publicCode);

        $stmt = $this->pdo->prepare(
            'SELECT card_number, card_code, grid_json
             FROM cards
             WHERE room_id = :room_id
             ORDER BY card_number ASC'
        );
        $stmt->execute([':room_id' => $roomId]);
        $rows = $stmt->fetchAll();

        if ($rows === []) {
            throw new BingoException(
                'Nenhuma cartela foi gerada para esta sala ainda.',
                404,
                'NO_CARDS'
            );
        }

        $cards = [];
        foreach ($rows as $r) {
            $cards[] = [
                'card_number' => (int) $r['card_number'],
                'card_code' => (string) $r['card_code'],
                'grid' => json_decode((string) $r['grid_json'], true, 512, JSON_THROW_ON_ERROR),
            ];
        }

        $prizeStmt = $this->pdo->prepare(
            'SELECT prize_order, description, game_mode
             FROM room_prizes
             WHERE room_id = :room_id
             ORDER BY prize_order ASC'
        );
        $prizeStmt->execute([':room_id' => $roomId]);
        $rawPrizes = $prizeStmt->fetchAll();

        $prizesForPdf = [];
        foreach ($rawPrizes as $pr) {
            $desc = trim((string) ($pr['description'] ?? ''));
            $pMode = isset($pr['game_mode']) && BingoRules::isValidMode((string) $pr['game_mode'])
                ? (string) $pr['game_mode']
                : null;
            if ($desc === '' || $pMode === null) {
                continue;
            }
            $prizesForPdf[] = [
                'prize_order' => (int) $pr['prize_order'],
                'description' => $desc,
                'game_mode' => $pMode,
                'game_mode_label' => BingoRules::modeLabel($pMode),
            ];
        }

        // Sala antiga sem lista real de prêmios (0 registros ou apenas o marcador genérico '1º prêmio' da migração)
        if (
            count($prizesForPdf) === 1
            && mb_strtolower($prizesForPdf[0]['description'], 'UTF-8') === '1º prêmio'
        ) {
            $prizesForPdf = [];
        }

        $rules = [
            'horizontal' => (bool) $room['rule_horizontal'],
            'vertical' => (bool) $room['rule_vertical'],
            'diagonal' => (bool) $room['rule_diagonal'],
        ];
        $gameMode = isset($room['game_mode']) && BingoRules::isValidMode((string) $room['game_mode'])
            ? (string) $room['game_mode']
            : null;
        $totalPrizes = max(1, (int) ($room['total_prizes'] ?? 1));

        return [
            'room' => [
                'public_code' => (string) $room['public_code'],
                'title' => (string) $room['title'],
                'total_prizes' => $totalPrizes,
                'prizes' => $prizesForPdf,
                'game_mode' => $gameMode,
                'game_mode_label' => BingoRules::modeLabel($gameMode),
                'mode_summary' => BingoRules::describeMode($gameMode, $rules),
                'rules' => $rules,
                'rules_labels' => BingoRules::describeActiveRules($rules),
                'cards_count' => count($cards),
            ],
            'cards' => $cards,
        ];
    }

    /**
     * @param array<int, array{prize_order: int, description: string, game_mode: string, rules: array{horizontal: bool, vertical: bool, diagonal: bool}}> $prizes
     */
    private function insertRoomPrizes(int $roomId, array $prizes): void
    {
        $ins = $this->pdo->prepare(
            'INSERT INTO room_prizes (room_id, prize_order, description, game_mode, rule_horizontal, rule_vertical, rule_diagonal, status, draw_count)
             VALUES (:room_id, :prize_order, :description, :game_mode, :rh, :rv, :rd, :status, 0)'
        );
        foreach ($prizes as $p) {
            $ins->execute([
                ':room_id' => $roomId,
                ':prize_order' => $p['prize_order'],
                ':description' => $p['description'],
                ':game_mode' => $p['game_mode'],
                ':rh' => $p['rules']['horizontal'] ? 1 : 0,
                ':rv' => $p['rules']['vertical'] ? 1 : 0,
                ':rd' => $p['rules']['diagonal'] ? 1 : 0,
                ':status' => 'pending',
            ]);
        }
    }

    private function hasAnyBallDrawn(int $roomId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM drawn_balls WHERE room_id = :room_id LIMIT 1');
        $stmt->execute([':room_id' => $roomId]);
        return $stmt->fetchColumn() !== false;
    }

    /**
     * @return array<string, mixed>
     */
    private function fetchRoomScoped(int $roomId, string $publicCode): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM rooms WHERE id = :id AND public_code = :public_code LIMIT 1'
        );
        $stmt->execute([
            ':id' => $roomId,
            ':public_code' => $publicCode,
        ]);
        $room = $stmt->fetch();

        if (!$room) {
            throw new BingoException('Sala não encontrada.', 404, 'ROOM_NOT_FOUND');
        }
        return $room;
    }

    /**
     * @return array<string, mixed>
     */
    private function lockRoomScoped(int $roomId, string $publicCode): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM rooms WHERE id = :id AND public_code = :public_code LIMIT 1 FOR UPDATE'
        );
        $stmt->execute([
            ':id' => $roomId,
            ':public_code' => $publicCode,
        ]);
        $room = $stmt->fetch();

        if (!$room) {
            throw new BingoException('Sala não encontrada.', 404, 'ROOM_NOT_FOUND');
        }
        return $room;
    }

    /**
     * @param array<string, mixed> $room
     * @return array<int, array<string, mixed>>
     */
    private function fetchRoomPrizes(int $roomId, array $room): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT prize_order, description, game_mode, rule_horizontal, rule_vertical, rule_diagonal, status, draw_count, started_at, finished_at
             FROM room_prizes
             WHERE room_id = :room_id
             ORDER BY prize_order ASC'
        );
        $stmt->execute([':room_id' => $roomId]);
        $rows = $stmt->fetchAll();

        if ($rows !== []) {
            return $rows;
        }

        // Compatibilidade com sala antiga que ainda não possuía registro em room_prizes
        $gameMode = isset($room['game_mode']) && BingoRules::isValidMode((string) $room['game_mode'])
            ? (string) $room['game_mode']
            : null;
        if ($gameMode === null) {
            return [];
        }

        return [[
            'prize_order' => 1,
            'description' => '1º prêmio',
            'game_mode' => $gameMode,
            'rule_horizontal' => (int) $room['rule_horizontal'],
            'rule_vertical' => (int) $room['rule_vertical'],
            'rule_diagonal' => (int) $room['rule_diagonal'],
            'status' => $room['status'] === 'finished' ? 'finished' : ($room['status'] === 'running' ? 'running' : 'pending'),
            'draw_count' => (int) $room['draw_count'],
            'started_at' => $room['started_at'],
            'finished_at' => $room['finished_at'],
        ]];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function fetchAllDrawnBalls(int $roomId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT prize_order, draw_order, ball_number, request_id, drawn_at
             FROM drawn_balls
             WHERE room_id = :room_id
             ORDER BY prize_order ASC, draw_order ASC'
        );
        $stmt->execute([':room_id' => $roomId]);

        $balls = [];
        foreach ($stmt->fetchAll() as $row) {
            $num = (int) $row['ball_number'];
            $balls[] = [
                'prize_order' => (int) $row['prize_order'],
                'draw_order' => (int) $row['draw_order'],
                'ball_number' => $num,
                'letter' => BingoRules::letterForBall($num),
                'ball_label' => BingoRules::formatBall($num),
                'request_id' => (string) $row['request_id'],
                'drawn_at' => (string) $row['drawn_at'],
            ];
        }
        return $balls;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function fetchDrawnBallsForPrize(int $roomId, int $prizeOrder): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT prize_order, draw_order, ball_number, request_id, drawn_at
             FROM drawn_balls
             WHERE room_id = :room_id AND prize_order = :prize_order
             ORDER BY draw_order ASC'
        );
        $stmt->execute([
            ':room_id' => $roomId,
            ':prize_order' => $prizeOrder,
        ]);

        $balls = [];
        foreach ($stmt->fetchAll() as $row) {
            $num = (int) $row['ball_number'];
            $balls[] = [
                'prize_order' => (int) $row['prize_order'],
                'draw_order' => (int) $row['draw_order'],
                'ball_number' => $num,
                'letter' => BingoRules::letterForBall($num),
                'ball_label' => BingoRules::formatBall($num),
                'request_id' => (string) $row['request_id'],
                'drawn_at' => (string) $row['drawn_at'],
            ];
        }
        return $balls;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function fetchAllVerifications(int $roomId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT prize_order, card_code, checked_at_draw_order, winning_draw_order, winning_ball_number, winning_lines_json, is_tie, verified_at
             FROM card_verifications
             WHERE room_id = :room_id
             ORDER BY prize_order ASC, winning_draw_order ASC, verified_at ASC, id ASC'
        );
        $stmt->execute([':room_id' => $roomId]);

        $items = [];
        foreach ($stmt->fetchAll() as $row) {
            $winBall = (int) $row['winning_ball_number'];
            $items[] = [
                'prize_order' => (int) $row['prize_order'],
                'card_code' => (string) $row['card_code'],
                'checked_at_draw_order' => (int) $row['checked_at_draw_order'],
                'winning_draw_order' => (int) $row['winning_draw_order'],
                'winning_ball_number' => $winBall,
                'winning_ball_label' => BingoRules::formatBall($winBall),
                'winning_lines' => json_decode((string) $row['winning_lines_json'], true, 512, JSON_THROW_ON_ERROR),
                'is_tie' => (bool) $row['is_tie'],
                'verified_at' => (string) $row['verified_at'],
            ];
        }
        return $items;
    }

    /**
     * @return array<int, array{card_number: int, card_code: string}>
     */
    private function fetchCardCodes(int $roomId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT card_number, card_code FROM cards WHERE room_id = :room_id ORDER BY card_number ASC'
        );
        $stmt->execute([':room_id' => $roomId]);

        $list = [];
        foreach ($stmt->fetchAll() as $row) {
            $list[] = [
                'card_number' => (int) $row['card_number'],
                'card_code' => (string) $row['card_code'],
            ];
        }
        return $list;
    }

    /**
     * @param array<string, mixed> $room
     * @param array<int, array<string, mixed>> $prizeRows
     * @param array<int, array<string, mixed>> $allDrawnBalls
     * @param array<int, array<string, mixed>> $allVerifications
     * @param array<int, array{card_number: int, card_code: string}> $cardCodes
     * @return array<string, mixed>
     */
    private function buildRoomPayload(
        array $room,
        array $prizeRows,
        array $allDrawnBalls,
        array $allVerifications,
        bool $isOrganizer,
        array $cardCodes
    ): array {
        $currentPrizeOrder = max(1, (int) ($room['current_prize_order'] ?? 1));
        $totalPrizes = max(1, count($prizeRows) > 0 ? count($prizeRows) : (int) ($room['total_prizes'] ?? 1));

        $ballsByPrize = [];
        foreach ($allDrawnBalls as $b) {
            $po = (int) $b['prize_order'];
            $ballsByPrize[$po][] = [
                'prize_order' => $po,
                'draw_order' => $b['draw_order'],
                'ball_number' => $b['ball_number'],
                'letter' => $b['letter'],
                'ball_label' => $b['ball_label'],
                'drawn_at' => $b['drawn_at'],
            ];
        }

        $verifsByPrize = [];
        foreach ($allVerifications as $v) {
            $po = (int) $v['prize_order'];
            $verifsByPrize[$po][] = $v;
        }

        $prizesPayload = [];
        $currentPrizePayload = null;
        foreach ($prizeRows as $p) {
            $po = (int) $p['prize_order'];
            $pRules = [
                'horizontal' => (bool) $p['rule_horizontal'],
                'vertical' => (bool) $p['rule_vertical'],
                'diagonal' => (bool) $p['rule_diagonal'],
            ];
            $pMode = (string) $p['game_mode'];
            $pBalls = $ballsByPrize[$po] ?? [];
            $pVerifs = $verifsByPrize[$po] ?? [];

            $item = [
                'prize_order' => $po,
                'description' => (string) $p['description'],
                'game_mode' => $pMode,
                'game_mode_label' => BingoRules::modeLabel($pMode),
                'rules' => $pRules,
                'rules_labels' => BingoRules::describeActiveRules($pRules),
                'mode_summary' => BingoRules::describeMode($pMode, $pRules),
                'status' => (string) $p['status'],
                'draw_count' => count($pBalls),
                'drawn_balls' => $pBalls,
                'winners' => $pVerifs,
                'started_at' => $p['started_at'],
                'finished_at' => $p['finished_at'],
            ];
            $prizesPayload[] = $item;
            if ($po === $currentPrizeOrder) {
                $currentPrizePayload = $item;
            }
        }

        $rules = $currentPrizePayload !== null
            ? $currentPrizePayload['rules']
            : [
                'horizontal' => (bool) $room['rule_horizontal'],
                'vertical' => (bool) $room['rule_vertical'],
                'diagonal' => (bool) $room['rule_diagonal'],
            ];

        $gameMode = $currentPrizePayload !== null
            ? (string) $currentPrizePayload['game_mode']
            : (isset($room['game_mode']) && BingoRules::isValidMode((string) $room['game_mode'])
                ? (string) $room['game_mode']
                : null);

        $currentBalls = $ballsByPrize[$currentPrizeOrder] ?? [];
        $currentVerifications = $verifsByPrize[$currentPrizeOrder] ?? [];
        $currentBall = $currentBalls !== [] ? $currentBalls[count($currentBalls) - 1] : null;
        $drawCount = count($currentBalls);
        $cardsCount = (int) $room['cards_count'];
        $totalDrawnAll = count($allDrawnBalls);
        $locked = ($room['status'] !== 'setup') || ($totalDrawnAll > 0);
        $cardsRequiredToStart = ($currentPrizeOrder === 1 && $drawCount === 0 && $room['status'] === 'setup' && $cardsCount < 1);
        $hasNextPrize = ($room['status'] !== 'finished' && $currentPrizeOrder < $totalPrizes);

        $payload = [
            'public_code' => (string) $room['public_code'],
            'title' => (string) $room['title'],
            'status' => (string) $room['status'],
            'current_prize_order' => $currentPrizeOrder,
            'total_prizes' => $totalPrizes,
            'has_next_prize' => $hasNextPrize,
            'current_prize' => $currentPrizePayload,
            'prizes' => $prizesPayload,
            'game_mode' => $gameMode,
            'game_mode_label' => BingoRules::modeLabel($gameMode),
            'mode_summary' => BingoRules::describeMode($gameMode, $rules),
            'cards_required_to_start' => $cardsRequiredToStart,
            'ready_to_draw' => ($gameMode !== null && !$cardsRequiredToStart && $room['status'] !== 'finished' && $drawCount < BingoRules::MAX_BALLS),
            'rules' => $rules,
            'rules_labels' => BingoRules::describeActiveRules($rules),
            'rules_locked' => $locked,
            'cards_locked' => $locked,
            'draw_count' => $drawCount,
            'total_drawn_all_prizes' => $totalDrawnAll,
            'remaining_balls' => BingoRules::MAX_BALLS - $drawCount,
            'current_ball' => $currentBall,
            'drawn_balls' => $currentBalls,
            'cards_count' => $cardsCount,
            'cards_generated_at' => $room['cards_generated_at'],
            'verifications' => $currentVerifications,
            'started_at' => $room['started_at'],
            'finished_at' => $room['finished_at'],
            'created_at' => $room['created_at'],
            'server_time' => date('Y-m-d H:i:s'),
        ];

        if ($isOrganizer) {
            $payload['card_codes'] = $cardCodes;
        }

        return $payload;
    }

    /**
     * @param array<int, mixed> $rawPrizes
     * @return array<int, array{prize_order: int, description: string, game_mode: string, rules: array{horizontal: bool, vertical: bool, diagonal: bool}}>
     */
    private function validatePrizesList(array $rawPrizes): array
    {
        $count = count($rawPrizes);
        if ($count < 1 || $count > self::MAX_PRIZES) {
            throw new BingoException(
                'Configure entre 1 e ' . self::MAX_PRIZES . ' prêmios para o seu bingo.',
                422,
                'INVALID_PRIZES_COUNT'
            );
        }

        $normalized = [];
        foreach (array_values($rawPrizes) as $idx => $raw) {
            $order = $idx + 1;
            if (!is_array($raw)) {
                throw new BingoException("Dados inválidos no {$order}º prêmio.", 422, 'INVALID_PRIZE');
            }
            $desc = trim(preg_replace('/\s+/', ' ', (string) ($raw['description'] ?? '')) ?? '');
            if ($desc === '') {
                throw new BingoException("Preencha a descrição do {$order}º prêmio.", 422, 'PRIZE_DESCRIPTION_REQUIRED');
            }
            if (function_exists('mb_substr')) {
                $desc = mb_substr($desc, 0, 160, 'UTF-8');
            } else {
                $desc = substr($desc, 0, 160);
            }

            $modeRaw = isset($raw['game_mode']) && is_string($raw['game_mode']) ? trim($raw['game_mode']) : null;
            if (!BingoRules::isValidMode($modeRaw)) {
                throw new BingoException("Escolha Quina ou Cartela cheia para o {$order}º prêmio.", 422, 'GAME_MODE_REQUIRED');
            }

            $pRulesRaw = is_array($raw['rules'] ?? null) ? $raw['rules'] : [];
            if ($modeRaw === BingoRules::MODE_QUINA) {
                $pRules = $this->validateRules($pRulesRaw);
            } else {
                $pRules = $this->normalizeRulesAllowEmpty($pRulesRaw);
            }

            $normalized[] = [
                'prize_order' => $order,
                'description' => $desc,
                'game_mode' => (string) $modeRaw,
                'rules' => $pRules,
            ];
        }

        return $normalized;
    }

    private function sanitizeTitle(string $title): string
    {
        $clean = trim(preg_replace('/\s+/', ' ', $title) ?? '');
        if ($clean === '') {
            return 'Bingando';
        }
        if (function_exists('mb_substr')) {
            return mb_substr($clean, 0, 120, 'UTF-8');
        }
        return substr($clean, 0, 120);
    }

    private function validateGameMode(?string $gameMode): string
    {
        if (!BingoRules::isValidMode($gameMode)) {
            throw new BingoException(
                'Selecione a modalidade da rodada: Quina ou Cartela cheia.',
                422,
                'GAME_MODE_REQUIRED'
            );
        }
        return (string) $gameMode;
    }

    /**
     * @param array{horizontal?: mixed, vertical?: mixed, diagonal?: mixed} $rules
     * @return array{horizontal: bool, vertical: bool, diagonal: bool}
     */
    private function normalizeRulesAllowEmpty(array $rules): array
    {
        return [
            'horizontal' => !empty($rules['horizontal']),
            'vertical' => !empty($rules['vertical']),
            'diagonal' => !empty($rules['diagonal']),
        ];
    }

    /**
     * @param array{horizontal?: mixed, vertical?: mixed, diagonal?: mixed} $rules
     * @return array{horizontal: bool, vertical: bool, diagonal: bool}
     */
    private function validateRules(array $rules): array
    {
        $horizontal = !empty($rules['horizontal']);
        $vertical = !empty($rules['vertical']);
        $diagonal = !empty($rules['diagonal']);

        if (!$horizontal && !$vertical && !$diagonal) {
            throw new BingoException(
                'No modo Quina, selecione pelo menos uma direção válida (horizontal, vertical e/ou diagonais).',
                422,
                'NO_RULES_SELECTED'
            );
        }

        return [
            'horizontal' => $horizontal,
            'vertical' => $vertical,
            'diagonal' => $diagonal,
        ];
    }
}
