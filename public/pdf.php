<?php
declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';

use Bingo\BingoException;
use Bingo\BingoService;
use Bingo\PdfGenerator;
use Bingo\Security;

try {
    $publicCode = (string) ($_GET['sala'] ?? '');
    $auth = Security::getAuthorizedRoom($publicCode);

    if ($auth === null) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Acesso negado. Somente o organizador autenticado desta sala pode baixar o PDF das cartelas.';
        exit;
    }

    $service = new BingoService();
    $data = $service->getCardsForPdf($auth['room_id'], $publicCode);
    $pdfBytes = PdfGenerator::renderCardsPdf($data['room'], $data['cards']);

    $filename = 'bingo-cartelas-' . $publicCode . '.pdf';

    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($pdfBytes));
    header('Cache-Control: private, no-store, max-age=0');
    echo $pdfBytes;
} catch (BingoException $e) {
    http_response_code($e->getHttpStatus());
    header('Content-Type: text/plain; charset=utf-8');
    echo $e->getMessage();
} catch (\Throwable $e) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Não foi possível gerar o PDF das cartelas.';
}
