<?php
declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';

use Bingo\BingoException;
use Bingo\BingoService;
use Bingo\Bootstrap;
use Bingo\InstagramFeedService;
use Bingo\Security;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

function jsonResponse(array $payload, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * @return array<string, mixed>
 */
function readJsonBody(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        throw new BingoException('Corpo da requisição JSON inválido.', 400, 'INVALID_JSON');
    }
    return $decoded;
}

function requireMethod(string $expected): void
{
    if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') !== $expected) {
        throw new BingoException("Método HTTP não permitido. Use {$expected}.", 405, 'METHOD_NOT_ALLOWED');
    }
}

/**
 * @return array{room_id: int, public_code: string, csrf_token: string}
 */
function requireOrganizerSession(string $publicCode, bool $checkCsrf): array
{
    if (!Security::isValidPublicCode($publicCode)) {
        throw new BingoException('Identificador da sala inválido.', 400, 'INVALID_ROOM_CODE');
    }

    $auth = Security::getAuthorizedRoom($publicCode);
    if ($auth === null) {
        throw new BingoException(
            'Acesso restrito ao organizador desta sala. Recupere a sala usando sua chave privada.',
            401,
            'UNAUTHORIZED'
        );
    }

    if ($checkCsrf) {
        $csrfHeader = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
        if (!Security::verifyCsrf($publicCode, is_string($csrfHeader) ? $csrfHeader : null)) {
            throw new BingoException(
                'Token de segurança inválido ou sessão expirada. Recarregue a página.',
                403,
                'INVALID_CSRF'
            );
        }
    }

    return [
        'room_id' => $auth['room_id'],
        'public_code' => $publicCode,
        'csrf_token' => $auth['csrf_token'],
    ];
}

try {
    $action = (string) ($_GET['action'] ?? '');
    $service = new BingoService();
    $baseUrl = Security::getBaseUrl();

    switch ($action) {
        case 'create_room':
            requireMethod('POST');
            $body = readJsonBody();
            $title = (string) ($body['title'] ?? 'Bingando');
            $gameMode = isset($body['game_mode']) && is_string($body['game_mode']) && trim($body['game_mode']) !== ''
                ? trim($body['game_mode'])
                : null;
            $rules = is_array($body['rules'] ?? null) ? $body['rules'] : [];
            $prizes = is_array($body['prizes'] ?? null) ? $body['prizes'] : [];

            $created = $service->createRoom($title, $rules, $gameMode, $prizes);
            $csrf = Security::grantRoomAccess($created['public_code'], $created['room_id']);

            $publicCode = $created['public_code'];
            $accessKey = $created['access_key'];

            jsonResponse([
                'ok' => true,
                'public_code' => $publicCode,
                'access_key' => $accessKey,
                'csrf_token' => $csrf,
                'organizer_url' => $baseUrl . '/sala.php?sala=' . rawurlencode($publicCode),
                'recovery_url' => $baseUrl . '/index.php#recuperar=' . rawurlencode($accessKey),
                'public_url' => $baseUrl . '/acompanhar.php?sala=' . rawurlencode($publicCode),
                'state' => $created['state'],
            ], 201);

        case 'recover_room':
            requireMethod('POST');
            $body = readJsonBody();
            $accessKey = (string) ($body['access_key'] ?? '');

            $auth = $service->authenticateByAccessKey($accessKey);
            $csrf = Security::grantRoomAccess($auth['public_code'], $auth['room_id']);
            $state = $service->getOrganizerRoomState($auth['room_id'], $auth['public_code']);

            jsonResponse([
                'ok' => true,
                'public_code' => $auth['public_code'],
                'csrf_token' => $csrf,
                'organizer_url' => $baseUrl . '/sala.php?sala=' . rawurlencode($auth['public_code']),
                'public_url' => $baseUrl . '/acompanhar.php?sala=' . rawurlencode($auth['public_code']),
                'state' => $state,
            ]);

        case 'room_state':
            requireMethod('GET');
            $publicCode = (string) ($_GET['sala'] ?? '');
            $checkRequestId = isset($_GET['check_request_id']) ? (string) $_GET['check_request_id'] : null;
            $auth = requireOrganizerSession($publicCode, false);

            $state = $service->getOrganizerRoomState($auth['room_id'], $auth['public_code'], $checkRequestId);
            jsonResponse([
                'ok' => true,
                'csrf_token' => $auth['csrf_token'],
                'public_url' => $baseUrl . '/acompanhar.php?sala=' . rawurlencode($auth['public_code']),
                'pdf_url' => $baseUrl . '/pdf.php?sala=' . rawurlencode($auth['public_code']),
                'state' => $state,
            ]);

        case 'public_state':
            requireMethod('GET');
            $publicCode = (string) ($_GET['sala'] ?? '');
            $state = $service->getPublicRoomState($publicCode);
            jsonResponse([
                'ok' => true,
                'state' => $state,
            ]);

        case 'update_rules':
            requireMethod('POST');
            $body = readJsonBody();
            $publicCode = (string) ($body['public_code'] ?? '');
            $auth = requireOrganizerSession($publicCode, true);

            $gameMode = isset($body['game_mode']) && is_string($body['game_mode']) && trim($body['game_mode']) !== ''
                ? trim($body['game_mode'])
                : null;
            $rules = is_array($body['rules'] ?? null) ? $body['rules'] : [];
            $prizes = is_array($body['prizes'] ?? null) ? $body['prizes'] : null;
            $title = array_key_exists('title', $body) ? (string) $body['title'] : null;

            $state = $service->updateRules($auth['room_id'], $auth['public_code'], $rules, $title, $gameMode, $prizes);
            jsonResponse([
                'ok' => true,
                'message' => 'Configuração do bingo salva com sucesso.',
                'state' => $state,
            ]);

        case 'generate_cards':
            requireMethod('POST');
            $body = readJsonBody();
            $publicCode = (string) ($body['public_code'] ?? '');
            $auth = requireOrganizerSession($publicCode, true);

            $quantity = (int) ($body['quantity'] ?? 0);
            $replaceExisting = !empty($body['replace_existing']);

            $state = $service->generateCards($auth['room_id'], $auth['public_code'], $quantity, $replaceExisting);
            jsonResponse([
                'ok' => true,
                'message' => "Foram geradas e registradas {$quantity} cartelas únicas no banco de dados.",
                'pdf_url' => $baseUrl . '/pdf.php?sala=' . rawurlencode($auth['public_code']),
                'state' => $state,
            ]);

        case 'draw_ball':
            requireMethod('POST');
            $body = readJsonBody();
            $publicCode = (string) ($body['public_code'] ?? '');
            $auth = requireOrganizerSession($publicCode, true);

            if (!isset($body['expected_draw_count']) || !is_numeric($body['expected_draw_count'])) {
                throw new BingoException('Informe expected_draw_count.', 422, 'MISSING_EXPECTED_COUNT');
            }

            $expectedDrawCount = (int) $body['expected_draw_count'];
            $expectedPrizeOrder = isset($body['expected_prize_order']) && is_numeric($body['expected_prize_order'])
                ? (int) $body['expected_prize_order']
                : null;
            $requestId = (string) ($body['request_id'] ?? '');

            $result = $service->drawBall($auth['room_id'], $auth['public_code'], $expectedDrawCount, $requestId, $expectedPrizeOrder);
            jsonResponse([
                'ok' => true,
                'idempotent_replay' => $result['idempotent_replay'],
                'drawn_ball' => $result['drawn_ball'],
                'state' => $result['state'],
            ]);

        case 'next_prize':
            requireMethod('POST');
            $body = readJsonBody();
            $publicCode = (string) ($body['public_code'] ?? '');
            $auth = requireOrganizerSession($publicCode, true);

            if (!isset($body['expected_prize_order']) || !is_numeric($body['expected_prize_order'])) {
                throw new BingoException('Informe expected_prize_order.', 422, 'MISSING_EXPECTED_PRIZE');
            }
            $expectedPrizeOrder = (int) $body['expected_prize_order'];

            $state = $service->nextPrize($auth['room_id'], $auth['public_code'], $expectedPrizeOrder);
            jsonResponse([
                'ok' => true,
                'message' => 'Prêmio avançado! Avise os participantes para limparem as marcações usando as mesmas cartelas.',
                'state' => $state,
            ]);

        case 'check_card':
            requireMethod('POST');
            $body = readJsonBody();
            $publicCode = (string) ($body['public_code'] ?? '');
            $auth = requireOrganizerSession($publicCode, true);

            $cardCode = (string) ($body['card_code'] ?? '');
            $result = $service->checkCard($auth['room_id'], $auth['public_code'], $cardCode);

            jsonResponse([
                'ok' => true,
                'card' => $result['card'],
                'evaluation' => $result['evaluation'],
                'is_tie' => $result['is_tie'],
                'tied_cards' => $result['tied_cards'],
                'state' => $result['state'],
            ]);

        case 'finish_room':
            requireMethod('POST');
            $body = readJsonBody();
            $publicCode = (string) ($body['public_code'] ?? '');
            $auth = requireOrganizerSession($publicCode, true);

            $state = $service->finishRoom($auth['room_id'], $auth['public_code']);
            jsonResponse([
                'ok' => true,
                'message' => 'Rodada encerrada com sucesso.',
                'state' => $state,
            ]);

        case 'instagram_posts':
            requireMethod('GET');
            $feedService = new InstagramFeedService();
            $feed = $feedService->getCachedPostsForDisplay();
            jsonResponse([
                'ok' => true,
                'visible' => $feed['visible'],
                'profile_handle' => $feed['profile_handle'],
                'updated_at' => $feed['updated_at'],
                'posts' => $feed['posts'],
            ]);

        default:
            throw new BingoException('Ação de API desconhecida.', 404, 'UNKNOWN_ACTION');
    }
} catch (BingoException $e) {
    $payload = array_merge([
        'ok' => false,
        'error' => $e->getMessage(),
        'code' => $e->getErrorCode(),
    ], $e->getExtra());
    jsonResponse($payload, $e->getHttpStatus());
} catch (\Throwable $e) {
    $debug = (bool) (Bootstrap::config()['app']['debug'] ?? false);
    jsonResponse([
        'ok' => false,
        'error' => $debug ? $e->getMessage() : 'Erro interno no servidor. Tente novamente em instantes.',
        'code' => 'INTERNAL_ERROR',
    ], 500);
}
