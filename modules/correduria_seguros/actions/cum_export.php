<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_cumplimiento.exportar'], ['POST', 'GET']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * CUMPLIMIENTO · exportación CSV/Excel/PDF del registro de documentos.
 * Acepta: format, period(+month/year/from/to) sobre la fecha de entrega
 * (COALESCE issued_date, created_at) y los filtros del listado (q, cli, pol,
 * tp, st, fi, cad). Emite el fichero y no devuelve array.
 */
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/mod_cumplimiento.php';

cs_require('exportar');

$src    = $_POST + $_GET;
$format = in_array(($src['format'] ?? 'csv'), ['csv', 'xls', 'pdf'], true) ? $src['format'] : 'csv';

[$where, $params, $chips] = cs_cum_filters($src);
[$from, $to, $pdesc] = cs_export_period($src);
if ($from) { $where .= ' AND date(COALESCE(d.issued_date, d.created_at)) >= ?'; $params[] = $from; }
if ($to)   { $where .= ' AND date(COALESCE(d.issued_date, d.created_at)) <= ?'; $params[] = $to; }
$desc = $pdesc . ($chips ? ' · ' . implode(' · ', array_column($chips, 'label')) : '');

$st = $pdo->prepare("SELECT d.*, c.nif AS client_nif, c.gdpr_consent,
        p.policy_number, f.original_name AS file_name
        FROM cs_compliance_docs d
        LEFT JOIN cs_clients c ON c.id = d.client_id
        LEFT JOIN cs_polizas p ON p.id = d.policy_id
        LEFT JOIN cs_files f   ON f.id = d.file_id
        WHERE {$where} ORDER BY d.created_at DESC, d.id DESC");
$st->execute($params);

$header = ['Tipo de documento', 'Cliente', 'NIF', 'Póliza', 'Estado', 'Entregado', 'Firmado', 'Caducidad', 'Fichero', 'RGPD cliente', 'Notas'];
$rows = [];
while ($d = $st->fetch()) {
    $rows[] = [
        cs_compliance_types()[$d['doc_type']] ?? $d['doc_type'],
        $d['client_name_cache'] ?: ('#' . $d['client_id']),
        $d['client_nif'],
        $d['policy_number'] ?: '',
        cs_compliance_statuses()[$d['status']]['label'] ?? $d['status'],
        cs_date_es($d['issued_date']),
        cs_date_es($d['signed_date']),
        cs_date_es($d['expiry_date']),
        $d['file_name'] ?: '',
        $d['gdpr_consent'] !== null ? ((int)$d['gdpr_consent'] ? 'Sí' : 'No') : '',
        (string)($d['notes'] ?? ''),
    ];
}

cs_export_emit($format, 'cumplimiento_' . date('Ymd'), $header, $rows, [
    'title' => 'Registro de cumplimiento normativo (DGSFP/RGPD)', 'filters' => $desc, 'orientation' => 'landscape',
]);
return;
