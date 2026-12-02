<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_tickets.exportar'], ['POST', 'GET']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * TICKETS · exportación CSV/Excel/PDF.
 * Acepta: format, period(+month/year/from/to sobre fecha de apertura),
 * filtros del listado (q,st,cat,pr,ori,ag,cli,pol,sin) o ids[] (selección).
 * Incluye las horas hasta la primera respuesta. Emite y no devuelve array.
 */
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/mod_tickets.php';

cs_require('exportar');

$src    = $_POST + $_GET;
$format = in_array(($src['format'] ?? 'csv'), ['csv', 'xls', 'pdf'], true) ? $src['format'] : 'csv';

$ids = array_values(array_filter(array_map('intval', (array)($src['ids'] ?? []))));
if ($ids) {
    $where = 't.id IN (' . implode(',', $ids) . ')';
    $params = [];
    $desc = 'Selección manual (' . count($ids) . ' tickets)';
} else {
    [$where, $params, $chips] = cs_tik_filters($src);
    [$from, $to, $pdesc] = cs_export_period($src);
    if ($from) { $where .= ' AND date(COALESCE(t.opened_at, t.created_at)) >= ?'; $params[] = $from; }
    if ($to)   { $where .= ' AND date(COALESCE(t.opened_at, t.created_at)) <= ?'; $params[] = $to; }
    $desc = $pdesc . ($chips ? ' · ' . implode(' · ', array_column($chips, 'label')) : '');
}

$st = $pdo->prepare("SELECT t.*, a.first_name AS agf, a.last_name AS agl,
        p.policy_number AS pol_num, sx.claim_number AS sin_num,
        (SELECT COUNT(*) FROM cs_ticket_responses r WHERE r.ticket_id = t.id) AS nresp,
        " . cs_sql_hours_diff($pdo, 't.first_response_at', 't.opened_at') . " AS fr_hours
        FROM cs_tickets t
        LEFT JOIN cs_agents a ON a.id = t.agent_id
        LEFT JOIN cs_polizas p ON p.id = t.policy_id
        LEFT JOIN cs_siniestros sx ON sx.id = t.siniestro_id
        WHERE {$where} ORDER BY t.ticket_number");
$st->execute($params);

$header = ['Nº ticket', 'Asunto', 'Categoría', 'Prioridad', 'Estado', 'Origen', 'Cliente', 'Póliza', 'Siniestro',
           'Agente', 'Respuestas', 'Abierto', '1ª respuesta', 'Horas 1ª respuesta', 'Resuelto', 'Cerrado'];
$rows = [];
while ($t = $st->fetch()) {
    $rows[] = [
        $t['ticket_number'], $t['title'],
        cs_ticket_categories()[$t['category']] ?? $t['category'],
        cs_priorities()[$t['priority']]['label'] ?? $t['priority'],
        cs_ticket_statuses()[$t['status']]['label'] ?? $t['status'],
        cs_ticket_origins()[$t['origin']] ?? $t['origin'],
        $t['client_name_cache'], $t['pol_num'] ?: '', $t['sin_num'] ?: '',
        trim(($t['agf'] ?? '') . ' ' . ($t['agl'] ?? '')) ?: 'Sin asignar',
        (int)$t['nresp'],
        cs_datetime_es($t['opened_at'] ?: $t['created_at']),
        $t['first_response_at'] ? cs_datetime_es($t['first_response_at']) : '',
        $t['fr_hours'] !== null ? number_format((float)$t['fr_hours'], 1, ',', '.') : '',
        $t['resolved_at'] ? cs_datetime_es($t['resolved_at']) : '',
        $t['closed_at'] ? cs_datetime_es($t['closed_at']) : '',
    ];
}

cs_export_emit($format, 'tickets_' . date('Ymd'), $header, $rows, [
    'title' => 'Tickets de atención al cliente', 'filters' => $desc, 'orientation' => 'landscape',
]);
return;
