<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_prospectos.exportar'], ['POST', 'GET']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * PROSPECTOS · exportación CSV/Excel/PDF (patrón cli_export).
 * Acepta: format, period(+month/year/from/to), filtros del pipeline
 * (q,stg,tp,og,ag,sc) o ids[] (export de selección desde la bulk-bar).
 * Emite el fichero y no devuelve array.
 */
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/mod_prospectos.php';

cs_require('exportar');

$src    = $_POST + $_GET;
$format = in_array(($src['format'] ?? 'csv'), ['csv', 'xls', 'pdf'], true) ? $src['format'] : 'csv';

$ids = array_values(array_filter(array_map('intval', (array)($src['ids'] ?? []))));
if ($ids) {
    $where = 'p.deleted_at IS NULL AND p.id IN (' . implode(',', $ids) . ')';
    $params = [];
    $desc = 'Selección manual (' . count($ids) . ' prospectos)';
} else {
    [$where, $params, $chips] = cs_pro_filters($src);
    [$from, $to, $pdesc] = cs_export_period($src);
    if ($from) { $where .= ' AND date(p.created_at) >= ?'; $params[] = $from; }
    if ($to)   { $where .= ' AND date(p.created_at) <= ?'; $params[] = $to; }
    $desc = $pdesc . ($chips ? ' · ' . implode(' · ', array_column($chips, 'label')) : '');
}

$st = $pdo->prepare("SELECT p.*, a.first_name AS agf, a.last_name AS agl
                     FROM cs_prospectos p LEFT JOIN cs_agents a ON a.id = p.agent_id
                     WHERE {$where} ORDER BY p.score DESC, p.created_at DESC");
$st->execute($params);

$stages = cs_prospect_stages();
$header = ['Lead', 'Nombre', 'Interés', 'Prima estimada', 'Etapa', 'Prob. %', 'Score', 'Origen',
           'Agente', 'Email', 'Teléfono', 'Próx. acción', 'Primer contacto', 'Motivo pérdida', 'Alta'];
$rows = [];
while ($p = $st->fetch()) {
    $rows[] = [
        $p['lead_number'], cs_pro_name($p),
        $p['insurance_type'] ? cs_type_label($p['insurance_type']) : '',
        $p['estimated_premium'] !== null ? number_format((float)$p['estimated_premium'], 2, ',', '.') : '',
        $stages[$p['stage']]['label'] ?? $p['stage'], (int)$p['probability'], (int)$p['score'],
        cs_prospect_origins()[$p['origin']]['label'] ?? $p['origin'],
        trim(($p['agf'] ?? '') . ' ' . ($p['agl'] ?? '')),
        $p['email'], $p['phone'],
        cs_date_es($p['expected_close_date']),
        $p['first_contact_at'] ? cs_date_es($p['first_contact_at']) : '—',
        $p['lost_reason'] ? (cs_lost_reasons()[$p['lost_reason']] ?? $p['lost_reason']) : '',
        cs_date_es($p['created_at']),
    ];
}

cs_export_emit($format, 'prospectos_' . date('Ymd'), $header, $rows, [
    'title' => 'Pipeline de prospectos', 'filters' => $desc, 'orientation' => 'landscape',
]);
return;
