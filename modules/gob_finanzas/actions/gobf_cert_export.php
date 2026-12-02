<?php
/**
 * gobf_cert_export · Exporta el listado de certificaciones (CSV/Excel/PDF) por
 * periodo. Emite el fichero con gob_export_emit y hace return; (no array).
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_finanzas_action_bootstrap(__FILE__, ['gobf_certificaciones.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$fmt = (string)($_POST['format'] ?? $_GET['format'] ?? 'csv');
[$desde, $hasta, $etiqueta] = gob_export_period($_POST + $_GET);

$where = '1=1'; $params = [];
if ($desde) { $where .= ' AND date(c.fecha) >= ?'; $params[] = $desde; }
if ($hasta) { $where .= ' AND date(c.fecha) <= ?'; $params[] = $hasta; }

$st = $pdo->prepare("SELECT c.*, f.numero AS factura_numero FROM gob_certificaciones c
                     LEFT JOIN gob_facturas f ON f.id = c.factura_id
                     WHERE $where ORDER BY c.fecha DESC, c.id DESC");
$st->execute($params);

$estados = gobf_estados_certificacion();
$rows = array_map(function ($r) use ($estados) {
    return [
        $r['numero'],
        gob_obra_label((int)$r['obra_id']),
        $r['fase'],
        gob_pct($r['pct_completado'], 0),
        gob_money($r['importe']),
        $estados[$r['estado']]['label'] ?? $r['estado'],
        $r['factura_numero'] ?: '—',
        (string)($r['evidencias'] ?? ''),
        gob_date_es($r['fecha']),
    ];
}, $st->fetchAll(PDO::FETCH_ASSOC));

gob_export_emit($fmt, 'certificaciones_' . $etiqueta,
    ['Nº', 'Obra', 'Fase / hito', '% completado', 'Valor', 'Estado', 'Factura', 'Evidencias', 'Fecha'],
    $rows, ['title' => 'Certificaciones de obra', 'filters' => $etiqueta, 'orientation' => 'landscape']);
return;
