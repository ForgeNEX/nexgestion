<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_comisiones.exportar'], ['POST', 'GET']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * COMISIONES · exportación CSV/Excel/PDF de las liquidaciones.
 * Acepta los filtros del listado (q, ag, cia, tp, st, pm, sub) + selector de
 * periodo del menú (period/month/year/from/to) aplicado sobre created_at, y
 * format. Emite el fichero y no devuelve array (regla ExportService §5).
 */
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/mod_comisiones.php';

cs_require('exportar');

$src    = $_POST + $_GET;
$format = in_array(($src['format'] ?? 'csv'), ['csv', 'xls', 'pdf'], true) ? $src['format'] : 'csv';

// El listado agrupa por agente; para exportar mostramos todas por defecto.
if (!isset($src['sub'])) $src['sub'] = 'todas';
[$where, $params, $chips] = cs_com_filters($src);

// Periodo del menú Exportar ▾ (sobre la fecha de generación de la comisión)
[$from, $to, $pdesc] = cs_export_period($src);
if ($from) { $where .= ' AND date(c.created_at) >= ?'; $params[] = $from; }
if ($to)   { $where .= ' AND date(c.created_at) <= ?'; $params[] = $to; }

$st = $pdo->prepare("SELECT c.* FROM cs_comisiones c WHERE {$where}
                     ORDER BY c.agent_name_cache, c.period_year DESC, c.period_month DESC, c.policy_number_cache");
$st->execute($params);

$header = ['Agente', 'Periodo', 'Póliza', 'Cliente', 'Compañía', 'Tipo', 'Prima', '%', 'Comisión', 'Estado', 'Pagada el'];
$rows = [];
$totCom = 0.0; $totPend = 0.0;
while ($c = $st->fetch()) {
    $totCom += (float)($c['commission_amount'] ?? 0);
    if ($c['status'] === 'pendiente') $totPend += (float)($c['commission_amount'] ?? 0);
    $rows[] = [
        $c['agent_name_cache'] ?: '—',
        sprintf('%02d/%04d', (int)$c['period_month'], (int)$c['period_year']),
        $c['policy_number_cache'] ?: ('#' . (int)$c['policy_id']),
        $c['client_name_cache'] ?: '—',
        $c['company_name_cache'] ?: '—',
        cs_type_label($c['insurance_type']),
        cs_money($c['premium_amount']),
        $c['commission_rate'] !== null ? cs_pct($c['commission_rate']) : '—',
        cs_money($c['commission_amount']),
        cs_commission_statuses()[$c['status']]['label'] ?? $c['status'],
        cs_date_es($c['paid_at']),
    ];
}

$desc = $pdesc . ($chips ? ' · ' . implode(' · ', array_column($chips, 'label')) : '');
$extra = '<div class="kv"><p><b>Comisiones:</b> ' . count($rows) . '</p>'
       . '<p><b>Total devengado:</b> ' . cs_money($totCom) . '</p>'
       . '<p><b>Pendiente de liquidar:</b> ' . cs_money($totPend) . '</p></div>';

cs_export_emit($format, 'comisiones_' . date('Ymd'), $header, $rows, [
    'title' => 'Comisiones · liquidaciones', 'filters' => $desc, 'orientation' => 'landscape',
    'extra_html' => $format === 'pdf' ? $extra : '',
]);
return;
