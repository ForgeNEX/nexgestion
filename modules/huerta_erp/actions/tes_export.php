<?php
/**
 * tes_export · Exporta los movimientos de tesorería (CSV/Excel/PDF) por
 * periodo (sobre la fecha prevista) respetando filtros de tipo/estado/búsqueda.
 * Se exportan los movimientos (lo que filtra la vista); los avales tienen su
 * propia sección en pantalla. Emite con hue_export_emit y return; (no array).
 */

require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_tesoreria.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/hue_cobros.php';

$fmt = (string)($_POST['format'] ?? $_GET['format'] ?? 'csv');
[$desde, $hasta, $etiqueta] = hue_export_period($_POST + $_GET);

[$where, $params, $chips] = hue_tes_filtros($_POST + $_GET);
$filtros = array_merge([$etiqueta], array_map(fn($c) => $c['label'], $chips));
if ($desde) { $where .= ' AND date(t.fecha_prevista) >= ?'; $params[] = $desde; }
if ($hasta) { $where .= ' AND date(t.fecha_prevista) <= ?'; $params[] = $hasta; }

$st = $pdo->prepare("SELECT t.*, f.numero AS factura_numero, cl.name AS cliente_nombre, ce.numero AS cert_numero
                     " . hue_tes_from_sql() . "
                     WHERE $where ORDER BY t.fecha_prevista DESC, t.id DESC");
$st->execute($params);

$tipos = hue_tipos_tesoreria();
$ests  = hue_estados_tesoreria();

$rows = array_map(function ($r) use ($tipos, $ests) {
    // Signo del flujo: los pagos restan, cobros y depósitos suman
    $neto = ($r['tipo'] === 'pago' ? -1 : 1) * (float)$r['importe'];
    return [
        $tipos[$r['tipo']]['label'] ?? $r['tipo'],
        $r['concepto'],
        hue_money($r['importe']),
        hue_money($neto),
        hue_date_es($r['fecha_prevista']),
        $r['fecha_real'] ? hue_date_es($r['fecha_real']) : '—',
        $ests[hue_tes_estado_efectivo($r)]['label'] ?? $r['estado'],
        (string)($r['cliente_nombre'] ?? '') ?: '—',
        $r['obra_id'] ? hue_obra_label((int)$r['obra_id']) : '—',
        (string)($r['cert_numero'] ?? '') ?: '—',
        (string)($r['factura_ref'] ?? '') ?: ($r['factura_numero'] ?: '—'),
    ];
}, $st->fetchAll(PDO::FETCH_ASSOC));

hue_export_emit($fmt, 'tesoreria_' . $etiqueta,
    ['Tipo', 'Concepto', 'Importe', 'Flujo neto', 'Fecha prevista', 'Fecha real', 'Estado', 'Cliente', 'Obra', 'Certificación', 'Factura'],
    $rows, ['title' => 'Tesorería y cobros', 'filters' => implode(' · ', $filtros), 'orientation' => 'landscape']);
return;
