<?php
require_once __DIR__ . '/../includes/bootstrap.php';
exigir_api_key();
$pdo = db();

$porStatus = array_fill_keys(array_keys(STATUS_SUPORTE), 0);
foreach ($pdo->query('SELECT status_suporte, COUNT(*) n FROM tickets GROUP BY status_suporte') as $r) {
    $porStatus[$r['status_suporte']] = (int) $r['n'];
}

$tempoMedio = $pdo->query(
    "SELECT AVG(TIMESTAMPDIFF(MINUTE, t.created_at, p.primeira)) FROM tickets t
       JOIN (SELECT ticket_id, MIN(created_at) primeira FROM mensagens_ticket
              WHERE remetente_tipo = 'atendente' GROUP BY ticket_id) p ON p.ticket_id = t.id"
)->fetchColumn();

$v = $pdo->query(
    "SELECT COUNT(*) total,
            SUM(status_prospeccao = 'venda_realizada') realizadas,
            COALESCE(SUM(CASE WHEN status_prospeccao = 'venda_realizada' THEN valor_estimado END), 0) valor
       FROM vendas_crm")->fetch();

responder_json([
    'tickets_por_status' => $porStatus,
    'tempo_medio_primeira_resposta_min' => $tempoMedio !== null ? round((float) $tempoMedio, 1) : null,
    'vendas_ativas' => [
        'prospeccoes' => (int) $v['total'],
        'realizadas' => (int) $v['realizadas'],
        'taxa_conversao_pct' => $v['total'] ? round($v['realizadas'] / $v['total'] * 100, 1) : 0,
        'valor_gerado' => (float) $v['valor'],
    ],
    'gerado_em' => date('c'),
]);
