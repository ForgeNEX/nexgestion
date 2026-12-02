<?php
/**
 * cert_export · Exporta el listado de certificaciones (CSV/Excel/PDF) por
 * periodo. Emite el fichero con hue_export_emit y hace return; (no array).
 */

require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_certificaciones.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/export.php';

$fmt = (string)($_POST['format'] ?? $_GET['format'] ?? 'csv');
[$desde, $hasta, $etiqueta] = hue_export_period($_POST + $_GET);

$where = '1=1'; $params = [];
if ($desde) { $where .= ' AND date(c.fecha) >= ?'; $params[] = $desde; }
if ($hasta) { $where .= ' AND date(c.fecha) <= ?'; $params[] = $hasta; }

$st = $pdo->prepare("SELECT c.*, c.factura_ref AS factura_numero FROM hue_certificaciones c
                     WHERE $where ORDER BY c.fecha DESC, c.id DESC");
$st->execute($params);

$estados = hue_estados_certificacion();
$rows = array_map(function ($r) use ($estados) {
    return [
        $r['numero'],
        hue_obra_label((int)$r['obra_id']),
        $r['fase'],
        hue_pct($r['pct_completado'], 0),
        hue_money($r['importe']),
        $estados[$r['estado']]['label'] ?? $r['estado'],
        $r['factura_numero'] ?: '—',
        (string)($r['evidencias'] ?? ''),
        hue_date_es($r['fecha']),
    ];
}, $st->fetchAll(PDO::FETCH_ASSOC));

hue_export_emit($fmt, 'certificaciones_' . $etiqueta,
    ['Nº', 'Obra', 'Fase / hito', '% completado', 'Valor', 'Estado', 'Factura', 'Evidencias', 'Fecha'],
    $rows, ['title' => 'Certificaciones de obra', 'filters' => $etiqueta, 'orientation' => 'landscape']);
return;
