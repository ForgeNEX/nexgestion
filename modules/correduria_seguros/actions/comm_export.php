<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_comunicaciones.ver'], ['POST', 'GET']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * COMUNICACIONES · exportación CSV/Excel/PDF (patrón cli_export).
 * Acepta: format, period(+month/year/from/to) sobre la fecha efectiva
 * COALESCE(completed_at, scheduled_at, created_at) y los filtros del listado
 * (q, ch, ag, cli, dir, st, from, to + pol, sin). Emite y no devuelve array.
 */
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/mod_comunicaciones.php';

cs_require('ver');

$src    = $_POST + $_GET;
$format = in_array(($src['format'] ?? 'csv'), ['csv', 'xls', 'pdf'], true) ? $src['format'] : 'csv';

[$where, $params, $chips] = cs_comm_filters($src);

// Filtros entrantes extra compartidos con la vista: pol / sin
$polF = (int)($src['pol'] ?? 0);
if ($polF > 0) {
    $where .= ' AND cm.policy_id = ?'; $params[] = $polF;
    $pRow = cs_fetch('cs_polizas', $polF, true);
    $chips[] = ['k' => 'pol', 'label' => 'Póliza: ' . ($pRow ? $pRow['policy_number'] : '#' . $polF)];
}
$sinF = (int)($src['sin'] ?? 0);
if ($sinF > 0) {
    $where .= ' AND cm.siniestro_id = ?'; $params[] = $sinF;
    $sRow = cs_fetch('cs_siniestros', $sinF, true);
    $chips[] = ['k' => 'sin', 'label' => 'Siniestro: ' . ($sRow ? $sRow['claim_number'] : '#' . $sinF)];
}

$dateExpr = 'date(COALESCE(cm.completed_at, cm.scheduled_at, cm.created_at))';
[$from, $to, $pdesc] = cs_export_period($src);
if ($from) { $where .= " AND {$dateExpr} >= ?"; $params[] = $from; }
if ($to)   { $where .= " AND {$dateExpr} <= ?"; $params[] = $to; }
$desc = $pdesc . ($chips ? ' · ' . implode(' · ', array_column($chips, 'label')) : '');

$st = $pdo->prepare("SELECT cm.*,
        c.client_type AS c_type, c.first_name AS c_first, c.last_name AS c_last, c.company_name AS c_company,
        pr.first_name AS p_first, pr.last_name AS p_last, pr.company_name AS p_company, pr.lead_number AS p_lead,
        po.policy_number AS pol_number, sn.claim_number AS sin_number,
        a.first_name AS ag_first, a.last_name AS ag_last
        FROM cs_communications cm
        LEFT JOIN cs_clients     c  ON c.id  = cm.client_id
        LEFT JOIN cs_prospectos  pr ON pr.id = cm.prospect_id
        LEFT JOIN cs_polizas     po ON po.id = cm.policy_id
        LEFT JOIN cs_siniestros  sn ON sn.id = cm.siniestro_id
        LEFT JOIN cs_agents      a  ON a.id  = cm.agent_id
        WHERE {$where} ORDER BY COALESCE(cm.completed_at, cm.scheduled_at, cm.created_at) DESC, cm.id DESC");
$st->execute($params);

$header = ['Fecha', 'Canal', 'Dirección', 'Estado', 'Cliente', 'Prospecto', 'Asunto', 'Resultado', 'Póliza', 'Siniestro', 'Duración (min)', 'Agente'];
$rows = [];
while ($r = $st->fetch()) { // cursor: sin cargar todo el historial de golpe
    $when = $r['status'] === 'planificada' ? $r['scheduled_at'] : ($r['completed_at'] ?: $r['created_at']);
    $cliName = $r['client_id'] ? ((($r['c_type'] ?? '') === 'empresa') ? (string)$r['c_company'] : trim(($r['c_first'] ?? '') . ' ' . ($r['c_last'] ?? ''))) : '';
    $proName = $r['prospect_id'] ? (trim(($r['p_first'] ?? '') . ' ' . ($r['p_last'] ?? '')) ?: ((string)$r['p_company'] ?: (string)$r['p_lead'])) : '';
    $rows[] = [
        cs_datetime_es($when),
        cs_channels()[$r['channel']]['label'] ?? $r['channel'],
        ucfirst((string)$r['direction']),
        cs_comm_statuses()[$r['status']]['label'] ?? $r['status'],
        $cliName, $proName,
        (string)($r['subject'] ?? ''), (string)($r['outcome'] ?? ''),
        (string)($r['pol_number'] ?? ''), (string)($r['sin_number'] ?? ''),
        $r['duration_minutes'] !== null ? (int)$r['duration_minutes'] : '',
        trim(($r['ag_first'] ?? '') . ' ' . ($r['ag_last'] ?? '')),
    ];
}

cs_export_emit($format, 'comunicaciones_' . date('Ymd'), $header, $rows, [
    'title' => 'Registro de comunicaciones', 'filters' => $desc, 'orientation' => 'landscape',
]);
return;
