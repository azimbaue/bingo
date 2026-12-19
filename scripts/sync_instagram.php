<?php
declare(strict_types=1);

/**
 * Script de atualização periódica das publicações públicas do Instagram da Gambare.
 * Deve ser agendado via Cron Job no servidor (fora da pasta pública) para atualizar
 * o cache local em storage/cache/instagram_posts.json sem impactar os visitantes.
 *
 * Exemplo de agendamento no hPanel da Hostinger (a cada 1 hora):
 *   0 * * * * /usr/bin/php /home/uXXXXXX/domains/seudominio.com.br/bingo-app/scripts/sync_instagram.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Este script deve ser executado apenas via CLI / Cron Job no servidor.';
    exit(1);
}

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Bootstrap.php';

\Bingo\Bootstrap::init(dirname(__DIR__));

$service = new \Bingo\InstagramFeedService();
$result = $service->syncFromApi();

echo sprintf(
    "[%s] status=%s count=%d - %s\n",
    date('Y-m-d H:i:s'),
    $result['status'],
    $result['count'],
    $result['message']
);

exit($result['ok'] ? 0 : 1);
