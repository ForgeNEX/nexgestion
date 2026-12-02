<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_documentos.exportar'], ['POST', 'GET']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * DOCUMENTOS · exportación CSV/Excel/PDF de METADATOS (no ficheros).
 * Acepta: format, period(+month/year/from/to), filtros del listado
 * (q, tp, cli, pol, sin, cad, vis) o ids[] (export de selección).
 * Mismo WHERE que la vista vía cs_doc_filters. Emite y no devuelve array.
 */
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/mod_documentos.php';

cs_require('exportar');

$src    = $_POST + $_GET;
$format = in_array(($src['format'] ?? 'csv'), ['csv', 'xls', 'pdf'], true) ? $src['format'] : 'csv';

$ids = array_values(array_filter(array_map('intval', (array)($src['ids'] ?? []))));
if ($ids) {
    $where  = 'd.deleted_at IS NULL AND d.id IN (' . implode(',', $ids) . ')';
    $params = [];
    $desc   = 'Selección manual (' . count($ids) . ' documentos)';
} else {
    // El periodo del menú Exportar manda sobre from/to del listado (misma columna)
    $srcF = $src;
    unset($srcF['from'], $srcF['to']);
    [$where, $params, $chips] = cs_doc_filters($srcF);
    $vis = (string)($src['vis'] ?? '');
    if ($vis === '1' || $vis === '0') {
        $where  .= ' AND f.is_client_visible = ' . (int)$vis;
        $chips[] = ['k' => 'vis', 'label' => $vis === '1' ? 'Visibles en portal' : 'Ocultos del portal'];
    }
    [$from, $to, $pdesc] = cs_export_period($src);
    if ($from) { $where .= ' AND date(d.created_at) >= ?'; $params[] = $from; }
    if ($to)   { $where .= ' AND date(d.created_at) <= ?'; $params[] = $to; }
    $desc = $pdesc . ($chips ? ' · ' . implode(' · ', array_column($chips, 'label')) : '');
}

$st = $pdo->prepare('SELECT d.*, f.original_name, f.stored_name, f.size_kb, f.is_client_visible,
        u.name AS uploader, p.policy_number, sx.claim_number,
        cl.client_type AS cl_type, cl.first_name, cl.last_name, cl.company_name
        FROM ' . cs_doc_from() . " WHERE {$where} ORDER BY d.created_at DESC, d.id DESC");
$st->execute($params);

$header = ['Título', 'Tipo', 'Versión', 'Cliente', 'Póliza', 'Siniestro', 'Formato',
           'Tamaño (KB)', 'Caducidad', 'Visible portal', 'Subido por', 'Fecha subida', 'Notas'];
$rows = [];
while ($d = $st->fetch()) {
    $rows[] = [
        $d['original_name'],
        cs_document_types()[$d['document_type']]['label'] ?? $d['document_type'],
        'v' . (int)$d['version'],
        $d['client_id'] ? cs_client_name(['client_type' => $d['cl_type'], 'first_name' => $d['first_name'],
                                          'last_name' => $d['last_name'], 'company_name' => $d['company_name']]) : '',
        (string)($d['policy_number'] ?? ''),
        (string)($d['claim_number'] ?? ''),
        strtoupper((string)pathinfo((string)$d['stored_name'], PATHINFO_EXTENSION)),
        (int)$d['size_kb'],
        $d['expiry_date'] ? cs_date_es($d['expiry_date']) : '',
        $d['is_client_visible'] ? 'Sí' : 'No',
        (string)($d['uploader'] ?? ''),
        cs_date_es($d['created_at']),
        (string)($d['notes'] ?? ''),
    ];
}

cs_export_emit($format, 'documentos_' . date('Ymd'), $header, $rows, [
    'title' => 'Gestión Documental', 'filters' => $desc, 'orientation' => 'landscape',
]);
return;
