<?php
/**
 * gobf_fac_export · Exporta facturas (CSV/Excel/PDF) por periodo (sobre fecha de
 * factura) respetando los filtros del listado (dirección, estado, búsqueda).
 * Emite con gob_export_emit y hace return; (no array).
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_finanzas_action_bootstrap(__FILE__, ['gobf_facturas.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$fmt = (string)($_POST['format'] ?? $_GET['format'] ?? 'csv');
[$desde, $hasta, $etiqueta] = gob_export_period($_POST + $_GET);

$where = '1=1'; $params = []; $filtros = [$etiqueta];

$dir = (string)($_POST['dir'] ?? $_GET['dir'] ?? '');
if (isset(gobf_direcciones_factura()[$dir])) {
    $where .= ' AND f.direccion = ?'; $params[] = $dir;
    $filtros[] = gobf_direcciones_factura()[$dir]['label'];
}
$est = (string)($_POST['est'] ?? $_GET['est'] ?? '');
if (isset(gobf_estados_factura()[$est])) {
    $where .= ' AND f.estado = ?'; $params[] = $est;
    $filtros[] = 'Estado: ' . gobf_estados_factura()[$est]['label'];
}
$q = trim((string)($_POST['q'] ?? $_GET['q'] ?? ''));
if ($q !== '') {
    $where .= ' AND (f.numero LIKE ? OR f.concepto LIKE ? OR c.name LIKE ? OR p.nombre LIKE ?)';
    $params[] = "%$q%"; $params[] = "%$q%"; $params[] = "%$q%"; $params[] = "%$q%";
    $filtros[] = '“' . $q . '”';
}
if ($desde) { $where .= ' AND date(f.fecha) >= ?'; $params[] = $desde; }
if ($hasta) { $where .= ' AND date(f.fecha) <= ?'; $params[] = $hasta; }

$st = $pdo->prepare("SELECT f.*, c.name AS cliente, p.nombre AS proveedor
                     FROM gob_facturas f
                     LEFT JOIN clients c ON c.id = f.client_id
                     LEFT JOIN gob_proveedores p ON p.id = f.proveedor_id
                     WHERE $where ORDER BY f.fecha DESC, f.id DESC");
$st->execute($params);

$dirs = gobf_direcciones_factura();
$ests = gobf_estados_factura();
$fps  = gob_formas_pago();
$cps  = gobf_condiciones_pago();

$rows = array_map(function ($r) use ($dirs, $ests, $fps, $cps) {
    return [
        $r['numero'],
        $dirs[$r['direccion']]['label'] ?? $r['direccion'],
        $r['direccion'] === 'emitida' ? (string)($r['cliente'] ?? '—') : (string)($r['proveedor'] ?? '—'),
        $r['obra_id'] ? gob_obra_label((int)$r['obra_id']) : '—',
        (string)($r['concepto'] ?? ''),
        gob_money($r['base']),
        gob_pct($r['iva_pct'], 0),
        gob_money($r['iva']),
        gob_money($r['total']),
        $fps[$r['forma_pago']]['label'] ?? $r['forma_pago'],
        $r['condicion_pago'] ? ($cps[$r['condicion_pago']]['label'] ?? $r['condicion_pago']) : '—',
        $ests[$r['estado']]['label'] ?? $r['estado'],
        gob_date_es($r['fecha']),
        $r['vencimiento'] ? gob_date_es($r['vencimiento']) : '—',
    ];
}, $st->fetchAll(PDO::FETCH_ASSOC));

gob_export_emit($fmt, 'facturas_' . $etiqueta,
    ['Nº', 'Dirección', 'Cliente / Proveedor', 'Obra', 'Concepto', 'Base', 'IVA %', 'IVA', 'Total', 'Forma de pago', 'Condición', 'Estado', 'Fecha', 'Vencimiento'],
    $rows, ['title' => 'Facturación', 'filters' => implode(' · ', $filtros), 'orientation' => 'landscape']);
return;
