<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_facturacion.exportar'], ['POST', 'GET']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * FACTURACIÓN · exportación CSV/Excel/PDF (patrón cli_export).
 * Acepta: format, period(+month/year/from/to) sobre la fecha de EMISIÓN,
 * y los filtros del listado (st,q,cli,pol,ag,tp,met,pm) vía cs_fac_filters.
 * Columnas contables completas. Emite el fichero y no devuelve array.
 */
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/mod_facturacion.php';

cs_require('exportar');

$src    = $_POST + $_GET;
$format = in_array(($src['format'] ?? 'csv'), ['csv', 'xls', 'pdf'], true) ? $src['format'] : 'csv';

[$where, $params, $chips] = cs_fac_filters($src);
[$from, $to, $pdesc] = cs_export_period($src);
if ($from) { $where .= ' AND date(f.issue_date) >= ?'; $params[] = $from; }
if ($to)   { $where .= ' AND date(f.issue_date) <= ?'; $params[] = $to; }
$stLabels = ['pendientes' => 'Pendientes de cobro', 'pagadas' => 'Pagadas', 'vencidas' => 'Vencidas', 'anuladas' => 'Anuladas', 'todas' => 'Todas'];
$desc = $pdesc . ' · Estado: ' . ($stLabels[(string)($src['st'] ?? 'pendientes')] ?? 'Pendientes de cobro')
      . ($chips ? ' · ' . implode(' · ', array_column($chips, 'label')) : '');

$st = $pdo->prepare("SELECT f.*, c.nif AS client_nif, a.first_name AS agf, a.last_name AS agl,
        (SELECT COUNT(*) FROM cs_factura_pagos p WHERE p.factura_id = f.id) AS nplazos,
        (SELECT COUNT(*) FROM cs_factura_pagos p WHERE p.factura_id = f.id AND p.status = 'pagado') AS nplazos_pag
        FROM cs_facturas f
        LEFT JOIN cs_clients c ON c.id = f.client_id
        LEFT JOIN cs_agents  a ON a.id = f.agent_id
        WHERE {$where} ORDER BY f.issue_date DESC, f.id DESC");
$st->execute($params);

$num = fn($v) => number_format((float)$v, 2, ',', '.');
$header = ['Nº Factura', 'Tipo', 'Fecha emisión', 'Vencimiento', 'Cliente', 'NIF', 'Póliza', 'Concepto',
           'Base imponible', '% IVA', 'Cuota IVA', 'Total', 'Estado', 'Método de pago', 'Fecha de cobro', 'Plazos', 'Agente'];
$rows = [];
$sumBase = 0.0; $sumIva = 0.0; $sumTotal = 0.0;
while ($f = $st->fetch()) {
    $sumBase += (float)$f['subtotal']; $sumIva += (float)$f['tax_amount']; $sumTotal += (float)$f['total'];
    $rows[] = [
        $f['invoice_number'],
        cs_invoice_types()[$f['invoice_type']]['label'] ?? $f['invoice_type'],
        cs_date_es($f['issue_date']), cs_date_es($f['due_date']),
        $f['client_name_cache'], $f['client_nif'], $f['policy_number_cache'], $f['concept'],
        $num($f['subtotal']), $num($f['tax_rate']), $num($f['tax_amount']), $num($f['total']),
        cs_invoice_statuses()[$f['status']]['label'] ?? $f['status'],
        $f['payment_method'] ? (cs_payment_methods()[$f['payment_method']] ?? $f['payment_method']) : '',
        cs_date_es($f['paid_at']) === '—' ? '' : cs_date_es($f['paid_at']),
        (int)$f['nplazos'] > 0 ? $f['nplazos_pag'] . '/' . $f['nplazos'] : '',
        trim(($f['agf'] ?? '') . ' ' . ($f['agl'] ?? '')),
    ];
}
$rows[] = ['TOTALES', '', '', '', '', '', '', count($rows) . ' factura(s)',
           $num($sumBase), '', $num($sumIva), $num($sumTotal), '', '', '', '', ''];

cs_export_emit($format, 'facturacion_' . date('Ymd'), $header, $rows, [
    'title' => 'Facturación y cobros', 'filters' => $desc, 'orientation' => 'landscape',
]);
return;
