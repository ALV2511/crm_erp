<?php
require_once __DIR__ . '/../includes/bootstrap.php';
exigir_api_key();

$squad = (string) ($_GET['squad'] ?? '');
if (!in_array($squad, ['estoque', 'financeiro', 'pdv', 'logistica'], true)) {
    responder_json(['erro' => 'Informe squad: estoque, financeiro, pdv ou logistica.'], 400);
}
$apos = max(0, (int) ($_GET['apos'] ?? 0));

$stmt = db()->prepare('SELECT id, tipo, referencia_id, payload, created_at FROM eventos_integracao
                        WHERE squad_destino = :s AND id > :a ORDER BY id LIMIT 100');
$stmt->execute([':s' => $squad, ':a' => $apos]);
$eventos = array_map(function ($ev) {
    $ev['id'] = (int) $ev['id'];
    $ev['referencia_id'] = (int) $ev['referencia_id'];
    $ev['payload'] = json_decode($ev['payload'], true);
    return $ev;
}, $stmt->fetchAll());

responder_json(['eventos' => $eventos]);
