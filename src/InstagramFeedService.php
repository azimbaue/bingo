<?php
declare(strict_types=1);

namespace Bingo;

/**
 * Serviço somente leitura para publicações recentes via API oficial da Meta com Instagram Login
 * (https://graph.instagram.com/me/media).
 *
 * - Não faz raspagem (scraping).
 * - Não solicita permissões de mensagens, comentários ou publicação.
 * - Atualiza o cache somente quando executado pelo agendador (cron) no servidor, nunca a cada visita.
 * - Em qualquer indisponibilidade (sem credenciais, token expirado, erro da API ou sem posts),
 *   retorna visible=false para que a interface oculte o bloco e mantenha apenas o card fixo.
 */
final class InstagramFeedService
{
    private const GRAPH_MEDIA_ENDPOINT = 'https://graph.instagram.com/me/media';
    private const MEDIA_FIELDS = 'id,caption,media_type,media_product_type,media_url,thumbnail_url,permalink,timestamp,children{media_type,media_url,thumbnail_url}';

    /** @var array<string, mixed> */
    private array $config;
    private string $cacheFile;
    /** @var callable|null */
    private $httpClient;

    /**
     * @param array<string, mixed>|null $instagramConfig
     * @param callable|null $httpClient Assinatura: fn(string $url, int $timeout): array{status: int, body: string, error: ?string}
     */
    public function __construct(?array $instagramConfig = null, ?string $cacheFile = null, ?callable $httpClient = null)
    {
        $cfg = $instagramConfig ?? (Bootstrap::config()['instagram'] ?? []);
        $this->config = is_array($cfg) ? $cfg : [];
        $this->cacheFile = $cacheFile ?? (Bootstrap::baseDir() . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'cache' . DIRECTORY_SEPARATOR . 'instagram_posts.json');
        $this->httpClient = $httpClient;
    }

    public function getCacheFilePath(): string
    {
        return $this->cacheFile;
    }

    public function isConfigured(): bool
    {
        $enabled = !empty($this->config['enabled']);
        $token = trim((string) ($this->config['access_token'] ?? ''));
        return $enabled && $token !== '';
    }

    public function getProfileHandle(): string
    {
        $handle = trim((string) ($this->config['profile_handle'] ?? ''));
        $handle = ltrim($handle, '@');
        if ($handle === '' || !preg_match('/^[A-Za-z0-9._]{1,30}$/', $handle)) {
            return '';
        }
        return $handle;
    }

    /**
     * Lê exclusivamente o cache salvo no servidor (rápido, sem chamadas externas durante a visita).
     *
     * @return array{visible: bool, profile_handle: string, updated_at: ?string, posts: array<int, array<string, mixed>>}
     */
    public function getCachedPostsForDisplay(?int $now = null): array
    {
        $nowTs = $now ?? time();
        $empty = [
            'visible' => false,
            'profile_handle' => $this->getProfileHandle(),
            'updated_at' => null,
            'posts' => [],
        ];

        if (!$this->isConfigured()) {
            return $empty;
        }

        if (!is_file($this->cacheFile)) {
            return $empty;
        }

        $raw = @file_get_contents($this->cacheFile);
        if ($raw === false || trim($raw) === '') {
            return $empty;
        }

        $data = json_decode($raw, true);
        if (!is_array($data) || ($data['status'] ?? '') !== 'ok') {
            return $empty;
        }

        $expiresAt = isset($data['expires_at_ts']) ? (int) $data['expires_at_ts'] : 0;
        if ($expiresAt > 0 && $nowTs > $expiresAt) {
            return $empty;
        }

        $posts = is_array($data['posts'] ?? null) ? $data['posts'] : [];
        $maxPosts = $this->getMaxPosts();
        $sanitized = [];
        foreach ($posts as $p) {
            if (!is_array($p)) {
                continue;
            }
            $imgUrl = self::sanitizeHttpsUrl((string) ($p['image_url'] ?? ''));
            $permalink = self::sanitizeInstagramPermalink((string) ($p['permalink'] ?? ''));
            if ($imgUrl === '' || $permalink === '') {
                continue;
            }
            $sanitized[] = [
                'id' => (string) ($p['id'] ?? ''),
                'media_type' => (string) ($p['media_type'] ?? 'IMAGE'),
                'is_reel' => !empty($p['is_reel']),
                'is_carousel' => !empty($p['is_carousel']),
                'image_url' => $imgUrl,
                'caption_short' => (string) ($p['caption_short'] ?? ''),
                'permalink' => $permalink,
                'timestamp' => (string) ($p['timestamp'] ?? ''),
            ];
            if (count($sanitized) >= $maxPosts) {
                break;
            }
        }

        if ($sanitized === []) {
            return $empty;
        }

        return [
            'visible' => true,
            'profile_handle' => $this->getProfileHandle() ?: (string) ($data['profile_handle'] ?? ''),
            'updated_at' => isset($data['updated_at']) ? (string) $data['updated_at'] : null,
            'posts' => $sanitized,
        ];
    }

    /**
     * Consulta a API oficial da Meta com Instagram Login e grava o cache local no servidor.
     * Deve ser chamado por tarefa agendada (cron), nunca durante o carregamento da página.
     *
     * @return array{ok: bool, status: string, count: int, message: string}
     */
    public function syncFromApi(?int $now = null): array
    {
        $nowTs = $now ?? time();

        if (!$this->isConfigured()) {
            $this->writeCachePayload([
                'status' => 'unconfigured',
                'updated_at' => date('c', $nowTs),
                'expires_at_ts' => 0,
                'profile_handle' => $this->getProfileHandle(),
                'posts' => [],
            ]);
            return [
                'ok' => false,
                'status' => 'unconfigured',
                'count' => 0,
                'message' => 'Integração do Instagram não configurada ou desabilitada em config/config.php.',
            ];
        }

        $token = trim((string) ($this->config['access_token'] ?? ''));
        $timeout = max(2, min(20, (int) ($this->config['request_timeout_seconds'] ?? 8)));
        $url = self::GRAPH_MEDIA_ENDPOINT . '?' . http_build_query([
            'fields' => self::MEDIA_FIELDS,
            'limit' => 12,
            'access_token' => $token,
        ]);

        $response = $this->performHttpGet($url, $timeout);
        if ($response['error'] !== null) {
            $this->writeFailureState('network_error', $nowTs);
            return [
                'ok' => false,
                'status' => 'network_error',
                'count' => 0,
                'message' => 'Falha de conexão com a API oficial da Meta.',
            ];
        }

        $decoded = json_decode($response['body'], true);
        if (!is_array($decoded)) {
            $this->writeFailureState('invalid_response', $nowTs);
            return [
                'ok' => false,
                'status' => 'invalid_response',
                'count' => 0,
                'message' => 'Resposta inválida recebida da API oficial da Meta.',
            ];
        }

        if ($response['status'] !== 200 || isset($decoded['error'])) {
            $errCode = (int) ($decoded['error']['code'] ?? 0);
            $isAuthError = in_array($response['status'], [401, 403], true) || $errCode === 190;
            $status = $isAuthError ? 'auth_expired' : 'api_error';
            $this->writeFailureState($status, $nowTs);
            return [
                'ok' => false,
                'status' => $status,
                'count' => 0,
                'message' => $isAuthError
                    ? 'Acesso da conta do Instagram expirado ou não autorizado (reautorize a conta profissional).'
                    : 'A API oficial da Meta retornou erro (HTTP ' . $response['status'] . ').',
            ];
        }

        $items = is_array($decoded['data'] ?? null) ? $decoded['data'] : [];
        $normalized = $this->normalizePosts($items, $this->getMaxPosts());

        $ttl = max(300, (int) ($this->config['cache_ttl_seconds'] ?? 7200));
        $status = $normalized !== [] ? 'ok' : 'empty';

        $this->writeCachePayload([
            'status' => $status,
            'updated_at' => date('c', $nowTs),
            'expires_at_ts' => $nowTs + $ttl,
            'profile_handle' => $this->getProfileHandle(),
            'posts' => $normalized,
        ]);

        return [
            'ok' => true,
            'status' => $status,
            'count' => count($normalized),
            'message' => $normalized !== []
                ? ('Cache atualizado com ' . count($normalized) . ' publicação(ões) recente(s).')
                : 'Nenhuma publicação pública elegível encontrada na conta.',
        ];
    }

    /**
     * Normaliza, ordena do mais novo para o mais antigo e limita a até $maxPosts.
     * - IMAGE: usa media_url
     * - CAROUSEL_ALBUM: usa imagem de capa (thumbnail_url, media_url ou primeiro filho IMAGE/thumbnail)
     * - VIDEO / REELS: usa APENAS a miniatura estática (thumbnail_url), nunca vídeo/autoplay
     *
     * @param array<int, mixed> $rawItems
     * @return array<int, array<string, mixed>>
     */
    public function normalizePosts(array $rawItems, int $maxPosts = 3): array
    {
        $maxPosts = max(1, min(3, $maxPosts));
        $valid = [];

        foreach ($rawItems as $item) {
            if (!is_array($item)) {
                continue;
            }

            $id = trim((string) ($item['id'] ?? ''));
            $permalink = self::sanitizeInstagramPermalink((string) ($item['permalink'] ?? ''));
            if ($id === '' || $permalink === '') {
                continue;
            }

            $mediaType = strtoupper(trim((string) ($item['media_type'] ?? '')));
            $productType = strtoupper(trim((string) ($item['media_product_type'] ?? '')));
            $isReel = ($productType === 'REELS');
            $isCarousel = ($mediaType === 'CAROUSEL_ALBUM');

            $imageUrl = $this->extractStaticCoverImage($item, $mediaType);
            if ($imageUrl === '') {
                continue;
            }

            $timestampStr = trim((string) ($item['timestamp'] ?? ''));
            $timestampUnix = $timestampStr !== '' ? (strtotime($timestampStr) ?: 0) : 0;

            $valid[] = [
                'id' => $id,
                'media_type' => $mediaType !== '' ? $mediaType : 'IMAGE',
                'is_reel' => $isReel,
                'is_carousel' => $isCarousel,
                'image_url' => $imageUrl,
                'caption_short' => self::shortenCaption((string) ($item['caption'] ?? ''), 115),
                'permalink' => $permalink,
                'timestamp' => $timestampStr,
                '_ts' => $timestampUnix,
            ];
        }

        usort($valid, static fn (array $a, array $b): int => $b['_ts'] <=> $a['_ts']);
        $sliced = array_slice($valid, 0, $maxPosts);

        return array_map(static function (array $p): array {
            unset($p['_ts']);
            return $p;
        }, $sliced);
    }

    /**
     * @param array<string, mixed> $item
     */
    private function extractStaticCoverImage(array $item, string $mediaType): string
    {
        $thumb = self::sanitizeHttpsUrl((string) ($item['thumbnail_url'] ?? ''));
        $media = self::sanitizeHttpsUrl((string) ($item['media_url'] ?? ''));

        if ($mediaType === 'VIDEO') {
            // Para Reels e vídeos, usar APENAS a miniatura estática (nunca media_url de vídeo)
            return $thumb;
        }

        if ($mediaType === 'CAROUSEL_ALBUM') {
            // Capa do carrossel: miniatura, imagem principal ou primeira imagem/miniatura nos filhos
            if ($thumb !== '') {
                return $thumb;
            }
            if ($media !== '' && !self::looksLikeVideoUrl($media)) {
                return $media;
            }
            $children = $item['children']['data'] ?? [];
            if (is_array($children)) {
                foreach ($children as $child) {
                    if (!is_array($child)) {
                        continue;
                    }
                    $cType = strtoupper(trim((string) ($child['media_type'] ?? '')));
                    $cThumb = self::sanitizeHttpsUrl((string) ($child['thumbnail_url'] ?? ''));
                    $cMedia = self::sanitizeHttpsUrl((string) ($child['media_url'] ?? ''));
                    if ($cType === 'VIDEO' && $cThumb !== '') {
                        return $cThumb;
                    }
                    if ($cType !== 'VIDEO' && $cMedia !== '' && !self::looksLikeVideoUrl($cMedia)) {
                        return $cMedia;
                    }
                }
            }
            return '';
        }

        // IMAGE padrão
        if ($media !== '' && !self::looksLikeVideoUrl($media)) {
            return $media;
        }
        return $thumb;
    }

    private function writeFailureState(string $status, int $nowTs): void
    {
        $this->writeCachePayload([
            'status' => $status,
            'updated_at' => date('c', $nowTs),
            'expires_at_ts' => 0,
            'profile_handle' => $this->getProfileHandle(),
            'posts' => [],
        ]);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function writeCachePayload(array $payload): void
    {
        $dir = dirname($this->cacheFile);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        if ($json === false) {
            return;
        }

        $tmpFile = $this->cacheFile . '.tmp.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmpFile, $json, LOCK_EX) !== false) {
            @rename($tmpFile, $this->cacheFile);
        }
    }

    /**
     * @return array{status: int, body: string, error: ?string}
     */
    private function performHttpGet(string $url, int $timeout): array
    {
        if ($this->httpClient !== null) {
            /** @var array{status: int, body: string, error: ?string} $custom */
            $custom = ($this->httpClient)($url, $timeout);
            return $custom;
        }

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($ch === false) {
                return ['status' => 0, 'body' => '', 'error' => 'curl_init failed'];
            }
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => $timeout,
                CURLOPT_CONNECTTIMEOUT => min(4, $timeout),
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_HTTPHEADER => ['Accept: application/json'],
            ]);
            $body = curl_exec($ch);
            $err = curl_error($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($body === false) {
                return ['status' => 0, 'body' => '', 'error' => $err !== '' ? $err : 'curl_exec failed'];
            }
            return ['status' => $status, 'body' => (string) $body, 'error' => null];
        }

        $ctx = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => $timeout,
                'ignore_errors' => true,
                'header' => "Accept: application/json\r\n",
            ],
        ]);
        $body = @file_get_contents($url, false, $ctx);
        if ($body === false) {
            return ['status' => 0, 'body' => '', 'error' => 'HTTP request failed'];
        }
        $status = 0;
        $headers = $http_response_header ?? [];
        if (isset($headers[0]) && preg_match('/\s(\d{3})\s/', $headers[0], $m)) {
            $status = (int) $m[1];
        }
        return ['status' => $status, 'body' => (string) $body, 'error' => null];
    }

    private function getMaxPosts(): int
    {
        $max = (int) ($this->config['max_posts'] ?? 3);
        return max(1, min(3, $max));
    }

    private static function shortenCaption(string $caption, int $maxLen): string
    {
        $clean = trim(preg_replace('/\s+/u', ' ', $caption) ?? '');
        if ($clean === '') {
            return 'Confira esta novidade no Instagram da Gambare.';
        }
        if (function_exists('mb_strlen') && function_exists('mb_substr')) {
            if (mb_strlen($clean, 'UTF-8') <= $maxLen) {
                return $clean;
            }
            $cut = mb_substr($clean, 0, $maxLen - 1, 'UTF-8');
            $lastSpace = mb_strrpos($cut, ' ', 0, 'UTF-8');
            if ($lastSpace !== false && $lastSpace > (int) ($maxLen * 0.6)) {
                $cut = mb_substr($cut, 0, $lastSpace, 'UTF-8');
            }
            return rtrim($cut, " \t\n\r.,;:-") . '…';
        }
        if (strlen($clean) <= $maxLen) {
            return $clean;
        }
        return rtrim(substr($clean, 0, $maxLen - 3)) . '...';
    }

    private static function sanitizeHttpsUrl(string $url): string
    {
        $trimmed = trim($url);
        if ($trimmed === '') {
            return '';
        }
        $parts = parse_url($trimmed);
        if (!is_array($parts)) {
            return '';
        }
        if (strtolower((string) ($parts['scheme'] ?? '')) !== 'https') {
            return '';
        }
        if (empty($parts['host'])) {
            return '';
        }
        return $trimmed;
    }

    private static function sanitizeInstagramPermalink(string $url): string
    {
        $safe = self::sanitizeHttpsUrl($url);
        if ($safe === '') {
            return '';
        }
        $host = strtolower((string) (parse_url($safe, PHP_URL_HOST) ?? ''));
        if ($host !== 'instagram.com' && $host !== 'www.instagram.com' && !str_ends_with($host, '.instagram.com')) {
            return '';
        }
        return $safe;
    }

    private static function looksLikeVideoUrl(string $url): bool
    {
        $path = strtolower((string) (parse_url($url, PHP_URL_PATH) ?? ''));
        return str_ends_with($path, '.mp4') || str_ends_with($path, '.mov') || str_ends_with($path, '.webm');
    }
}
