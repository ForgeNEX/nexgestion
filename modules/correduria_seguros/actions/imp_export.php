<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_importacion.exportar'], ['POST', 'GET']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * IMPORTACIÓN · exportación masiva de una entidad (clientes, pólizas,
 * prospectos, siniestros o facturas) desde el centro de import/export.
 * Acepta entity, format y periodo (period/month/year/from/to). Emite el fichero.
 */
require_once __DIR__ . '/../includes/export.php';

cs_require('exportar');

$src    = $_POST + $_GET;
$entity = (string)($src['entity'] ?? 'clientes');
$format = in_array(($src['format'] ?? 'csv'), ['csv', 'xls', 'pdf'], true) ? $src['format'] : 'csv';
[$from, $to, $pdesc] = cs_export_period($src);

$defs = [
    'clientes'   => ['table' => 'cs_clients',    'title' => 'Clientes'],
    'polizas'    => ['table' => 'cs_polizas',    'title' => 'Pólizas'],
    'prospectos' => ['table' => 'cs_prospectos', 'title' => 'Prospectos'],
    'siniestros' => ['table' => 'cs_siniestros', 'title' => 'Siniestros'],
    'facturas'   => ['table' => 'cs_facturas',   'title' => 'Facturas'],
];
if (!isset($defs[$entity])) $entity = 'clientes';
$def = $defs[$entity];

$where = 'deleted_at IS NULL';
$params = [];
if ($from) { $where .= ' AND date(created_at) >= ?'; $params[] = $from; }
if ($to)   { $where .= ' AND date(created_at) <= ?'; $params[] = $to; }
$st = $pdo->prepare("SELECT * FROM {$def['table']} WHERE {$where} ORDER BY id DESC");
$st->execute($params);
$data = $st->fetchAll();

switch ($entity) {
    case 'clientes':
        $header = ['Nombre', 'NIF', 'Tipo', 'Email', 'Teléfono', 'Provincia', 'Estado', 'Origen', 'Alta'];
        $rows = array_map(fn($c) => [cs_client_name($c), $c['nif'], cs_client_types()[$c['client_type']]['label'] ?? $c['client_type'],
            $c['email'], $c['phone_mobile'], $c['province'], cs_client_statuses()[$c['status']]['label'] ?? $c['status'],
            cs_client_origins()[$c['origin']]['label'] ?? $c['origin'], cs_date_es($c['created_at'])], $data);
        break;
    case 'polizas':
        $header = ['Nº póliza', 'Ramo', 'Compañía', 'Cliente', 'Inicio', 'Vencimiento', 'Prima anual', 'Estado'];
        $rows = array_map(fn($p) => [$p['policy_number'], cs_type_label($p['insurance_type']), $p['company_name_cache'],
            $p['client_name_cache'], cs_date_es($p['start_date']), cs_date_es($p['end_date']),
            cs_money($p['premium_annual']), cs_policy_statuses()[$p['status']]['label'] ?? $p['status']], $data);
        break;
    case 'prospectos':
        $header = ['Nº lead', 'Nombre', 'Empresa', 'Email', 'Teléfono', 'Origen', 'Ramo', 'Prima est.', 'Etapa', 'Score'];
        $rows = array_map(fn($p) => [$p['lead_number'], trim(($p['first_name'] ?? '') . ' ' . ($p['last_name'] ?? '')),
            $p['company_name'], $p['email'], $p['phone'], cs_prospect_origins()[$p['origin']]['label'] ?? $p['origin'],
            cs_type_label($p['insurance_type']), cs_money($p['estimated_premium']),
            cs_prospect_stages()[$p['stage']]['label'] ?? $p['stage'], (int)$p['score']], $data);
        break;
    case 'siniestros':
        $header = ['Nº siniestro', 'Cliente', 'Póliza', 'Tipo', 'Declarado', 'Estado', 'Estimado', 'Liquidado'];
        $rows = array_map(fn($s) => [$s['claim_number'], $s['client_name_cache'], $s['policy_number_cache'],
            cs_type_label($s['type']), cs_date_es($s['report_date']), cs_claim_statuses()[$s['status']]['label'] ?? $s['status'],
            cs_money($s['estimated_amount']), cs_money($s['settled_amount'])], $data);
        break;
    case 'facturas':
        $header = ['Nº factura', 'Tipo', 'Cliente', 'Emisión', 'Vencimiento', 'Total', 'Estado'];
        $rows = array_map(fn($f) => [$f['invoice_number'], cs_invoice_types()[$f['invoice_type']]['label'] ?? $f['invoice_type'],
            $f['client_name_cache'], cs_date_es($f['issue_date']), cs_date_es($f['due_date']),
            cs_money($f['total']), cs_invoice_statuses()[$f['status']]['label'] ?? $f['status']], $data);
        break;
    default:
        $header = []; $rows = [];
}

cs_export_emit($format, $entity . '_export_' . date('Ymd'), $header, $rows, [
    'title' => 'Exportación · ' . $def['title'], 'filters' => $pdesc, 'orientation' => 'landscape',
]);
return;
