<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_siniestros.exportar'], ['POST', 'GET']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * SINIESTROS · exportación CSV/Excel/PDF.
 * Acepta: format, period(+month/year/from/to sobre la fecha de apertura),
 * filtros del listado (q,st,tp,pr,ag,cli,cia,per,pol,fd,fh,rd,rh) o ids[]
 * (export de selección). Emite el fichero y no devuelve array.
 */
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/mod_siniestros.php';

cs_require('exportar');

$src    = $_POST + $_GET;
$format = in_array(($src['format'] ?? 'csv'), ['csv', 'xls', 'pdf'], true) ? $src['format'] : 'csv';

$ids = array_values(array_filter(array_map('intval', (array)($src['ids'] ?? []))));
if ($ids) {
    $where = 's.deleted_at IS NULL AND s.id IN (' . implode(',', $ids) . ')' . cs_scope_sql('s');
    $params = [];
    $desc = 'Selección manual (' . count($ids) . ' siniestros)';
} else {
    // pseudo-estado "pendientes" (doc + peritación) del KPI del listado
    $pendientes = ($src['st'] ?? '') === 'pendientes';
    if ($pendientes) unset($src['st']);
    [$where, $params, $chips] = cs_sin_filters($src);
    if ($pendientes) {
        $where .= " AND s.status IN ('pendiente_documentacion','pendiente_peritacion')";
        $chips[] = ['k' => 'st', 'label' => 'Estado: pend. doc/peritación'];
    }
    $polId = (int)($src['pol'] ?? 0);
    if ($polId > 0) {
        $where .= ' AND s.policy_id = ?'; $params[] = $polId;
        $chips[] = ['k' => 'pol', 'label' => 'Póliza #' . $polId];
    }
    [$from, $to, $pdesc] = cs_export_period($src);
    if ($from) { $where .= ' AND date(s.report_date) >= ?'; $params[] = $from; }
    if ($to)   { $where .= ' AND date(s.report_date) <= ?'; $params[] = $to; }
    $desc = $pdesc . ($chips ? ' · ' . implode(' · ', array_column($chips, 'label')) : '');
}

$st = $pdo->prepare("SELECT s.*,
        " . cs_sql_days_diff($pdo, 'COALESCE(date(s.settled_at), CURRENT_DATE)', 'date(s.report_date)') . " AS dias_abierto,
        a.first_name AS agf, a.last_name AS agl
        FROM cs_siniestros s LEFT JOIN cs_agents a ON a.id = s.agent_id
        WHERE {$where} ORDER BY s.report_date DESC, s.id DESC");
$st->execute($params);

$header = ['Nº siniestro', 'Ref. compañía', 'Cliente', 'Póliza', 'Compañía', 'Tipo', 'F. ocurrencia', 'F. apertura',
           'Estado', 'Prioridad', 'Reclamado', 'Indemnizado', 'F. resolución', 'Días abierto', 'Perito', 'Agente', 'Descripción'];
$rows = [];
while ($x = $st->fetch()) {
    $rows[] = [
        $x['claim_number'], $x['company_claim_number'] ?: '', $x['client_name_cache'], $x['policy_number_cache'],
        $x['company_name_cache'], cs_type_label($x['type']), cs_date_es($x['incident_date']), cs_date_es($x['report_date']),
        cs_claim_statuses()[$x['status']]['label'] ?? $x['status'], cs_priorities()[$x['priority']]['label'] ?? $x['priority'],
        $x['estimated_amount'] !== null ? number_format((float)$x['estimated_amount'], 2, ',', '.') : '',
        $x['settled_amount'] !== null ? number_format((float)$x['settled_amount'], 2, ',', '.') : '',
        $x['settled_at'] ? cs_date_es($x['settled_at']) : '',
        $x['report_date'] ? max(0, (int)$x['dias_abierto']) : '',
        $x['adjuster_name'] ?: '', trim(($x['agf'] ?? '') . ' ' . ($x['agl'] ?? '')),
        (string)$x['description'],
    ];
}

cs_export_emit($format, 'siniestros_' . date('Ymd'), $header, $rows, [
    'title' => 'Siniestros', 'filters' => $desc, 'orientation' => 'landscape',
]);
return;
