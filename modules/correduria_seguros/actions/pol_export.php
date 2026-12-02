<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_polizas.exportar'], ['POST', 'GET']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * PÓLIZAS · exportación CSV/Excel/PDF (patrón cli_export).
 * Acepta: format, period(+month/year/from/to → filtra por fecha de inicio),
 * filtros del listado (q,tp,st,cia,ag,cli,vd,vh,fr) o ids[] (export de
 * selección). Emite el fichero y no devuelve array.
 */
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/mod_polizas.php';

cs_require('exportar');

$src    = $_POST + $_GET;
$format = in_array(($src['format'] ?? 'csv'), ['csv', 'xls', 'pdf'], true) ? $src['format'] : 'csv';

$ids = array_values(array_filter(array_map('intval', (array)($src['ids'] ?? []))));
if ($ids) {
    $where  = 'p.deleted_at IS NULL AND p.id IN (' . implode(',', $ids) . ')';
    $params = [];
    $desc   = 'Selección manual (' . count($ids) . ' pólizas)';
} else {
    [$where, $params, $chips] = cs_pol_filters($src);
    [$from, $to, $pdesc] = cs_export_period($src);
    if ($from) { $where .= ' AND date(p.start_date) >= ?'; $params[] = $from; }
    if ($to)   { $where .= ' AND date(p.start_date) <= ?'; $params[] = $to; }
    $desc = $pdesc . ($chips ? ' · ' . implode(' · ', array_column($chips, 'label')) : '');
}

$st = $pdo->prepare("SELECT p.* FROM cs_polizas p WHERE {$where} ORDER BY p.end_date, p.id");
$st->execute($params);

$header = ['Nº póliza', 'Cliente', 'Tipo', 'Ramo', 'Compañía', 'Inicio', 'Vencimiento', 'Prima anual',
           'Cuota', 'Periodicidad', 'Forma de pago', 'Estado', 'Agente', 'Comisión %', 'Origen'];
$rows = [];
while ($p = $st->fetch()) {
    $rows[] = [
        $p['policy_number'], $p['client_name_cache'], cs_type_label($p['insurance_type']), $p['insurance_ramo'],
        $p['company_name_cache'], cs_date_es($p['start_date']), cs_date_es($p['end_date']),
        number_format((float)$p['premium_annual'], 2, ',', '.'),
        $p['premium_amount'] !== null ? number_format((float)$p['premium_amount'], 2, ',', '.') : '',
        cs_frequencies()[$p['payment_frequency']]['label'] ?? $p['payment_frequency'],
        cs_payment_methods()[$p['payment_method']] ?? '',
        cs_policy_statuses()[$p['status']]['label'] ?? $p['status'],
        $p['agent_name_cache'],
        $p['commission_rate'] !== null ? number_format((float)$p['commission_rate'], 2, ',', '.') : '',
        cs_pol_origins()[$p['origin']] ?? $p['origin'],
    ];
}

cs_export_emit($format, 'polizas_' . date('Ymd'), $header, $rows, [
    'title' => 'Cartera de pólizas', 'filters' => $desc, 'orientation' => 'landscape',
]);
return;
