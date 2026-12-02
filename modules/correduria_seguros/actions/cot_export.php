<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_cotizaciones.exportar'], ['POST', 'GET']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * COTIZACIONES · exportación CSV/Excel/PDF (patrón cli_export).
 * Acepta: format, period(+month/year/from/to → filtra por fecha de creación),
 * filtros del listado (q,st,tp,ag,cli,cia,fd,fh) o ids[] (selección).
 * Emite el fichero y no devuelve array.
 */
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/mod_cotizaciones.php';

cs_require('exportar');

$src    = $_POST + $_GET;
$format = in_array(($src['format'] ?? 'csv'), ['csv', 'xls', 'pdf'], true) ? $src['format'] : 'csv';

$ids = array_values(array_filter(array_map('intval', (array)($src['ids'] ?? []))));
if ($ids) {
    $where  = 'q.deleted_at IS NULL AND q.id IN (' . implode(',', $ids) . ')';
    $params = [];
    $desc   = 'Selección manual (' . count($ids) . ' cotizaciones)';
} else {
    [$where, $params, $chips] = cs_cot_filters($src);
    [$from, $to, $pdesc] = cs_export_period($src);
    if ($from) { $where .= ' AND date(q.created_at) >= ?'; $params[] = $from; }
    if ($to)   { $where .= ' AND date(q.created_at) <= ?'; $params[] = $to; }
    $desc = $pdesc . ($chips ? ' · ' . implode(' · ', array_column($chips, 'label')) : '');
}

$st = $pdo->prepare("SELECT q.*,
        (SELECT COUNT(*) FROM cs_cotizacion_opciones o WHERE o.cotizacion_id = q.id) AS nopt,
        (SELECT MIN(o.premium_annual) FROM cs_cotizacion_opciones o WHERE o.cotizacion_id = q.id) AS best_premium,
        (SELECT o.company_name_cache FROM cs_cotizacion_opciones o WHERE o.cotizacion_id = q.id AND o.is_recommended = 1 LIMIT 1) AS recommended_cia,
        a.first_name AS agf, a.last_name AS agl
        FROM cs_cotizaciones q LEFT JOIN cs_agents a ON a.id = q.agent_id
        WHERE {$where} ORDER BY q.created_at DESC, q.id DESC");
$st->execute($params);

$header = ['Nº cotización', 'Cliente / Prospecto', 'Tipo', 'Riesgo', 'Objeto asegurado', 'Opciones',
           'Mejor prima', 'Cía. recomendada', 'Estado', 'Enviada', 'Válida hasta', 'Agente', 'Creada'];
$rows = [];
while ($q = $st->fetch()) {
    $rows[] = [
        $q['quote_number'],
        $q['client_name_cache'] ?: cs_cot_target_name($q),
        cs_type_label($q['insurance_type']),
        $q['risk_description'],
        $q['insured_object'],
        (int)$q['nopt'],
        $q['best_premium'] !== null ? number_format((float)$q['best_premium'], 2, ',', '.') : '',
        $q['recommended_cia'],
        cs_quote_statuses()[$q['status']]['label'] ?? $q['status'],
        $q['sent_at'] ? cs_date_es($q['sent_at']) : '',
        cs_date_es($q['valid_until']),
        trim(($q['agf'] ?? '') . ' ' . ($q['agl'] ?? '')),
        cs_date_es($q['created_at']),
    ];
}

cs_export_emit($format, 'cotizaciones_' . date('Ymd'), $header, $rows, [
    'title' => 'Multicotización · propuestas', 'filters' => $desc, 'orientation' => 'landscape',
]);
return;
