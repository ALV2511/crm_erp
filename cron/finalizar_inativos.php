<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/TicketService.php';

$horas = max(1, (int) ($argv[1] ?? 24));
$total = (new TicketService(db()))->finalizarInativos($horas);
echo "Tickets finalizados por inatividade (> {$horas}h): $total\n";
