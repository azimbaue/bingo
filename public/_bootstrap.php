<?php
declare(strict_types=1);

/**
 * Localiza a pasta privada do aplicativo FORA de qualquer raiz pública (inclusive public_html/).
 *
 * Estruturas suportadas automaticamente:
 * 1) Variável de ambiente opcional BINGO_PRIVATE_DIR (se definida no servidor)
 * 2) Subdomínio com raiz própria (ex.: .../domains/bingo.webexpresso.com.br/public_html/)
 *    -> pasta privada em .../domains/bingo.webexpresso.com.br/bingo-app/
 * 3) Subdomínio em subpasta do domínio principal (ex.: .../domains/webexpresso.com.br/public_html/bingo/)
 *    -> pasta privada em .../domains/webexpresso.com.br/bingo-app/ (fora de public_html/)
 * 4) Desenvolvimento local (public/ dentro da raiz do projeto)
 *
 * Se no seu servidor a pasta privada tiver outro nome ou caminho, adicione o caminho
 * absoluto como primeiro item de $candidates (mantendo-o fora de public_html/).
 */
$candidates = [];

$envPrivateDir = getenv('BINGO_PRIVATE_DIR');
if (is_string($envPrivateDir) && trim($envPrivateDir) !== '') {
    $candidates[] = rtrim(trim($envPrivateDir), '/\\');
}

$candidates[] = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'bingo-app';
$candidates[] = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'bingo-app';
$candidates[] = dirname(__DIR__);

$appBaseDir = null;
foreach ($candidates as $dir) {
    if (is_file($dir . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Bootstrap.php')) {
        $appBaseDir = $dir;
        break;
    }
}

if ($appBaseDir === null) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Pasta privada do aplicativo (bingo-app/src) não encontrada. Consulte o arquivo PUBLICAR.md.';
    exit;
}

require_once $appBaseDir . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Bootstrap.php';
\Bingo\Bootstrap::init($appBaseDir);
