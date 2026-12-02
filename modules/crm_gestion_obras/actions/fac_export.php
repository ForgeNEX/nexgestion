<?php
/**
 * fac_export · Exporta facturas (CSV/Excel/PDF) por periodo (sobre fecha de
 * factura) respetando los filtros del listado (dirección, estado, búsqueda).
 * Emite con go_export_emit y hace return; (no array).
 */

require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_facturas.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/export.php';

$fmt = (string)($_POST['format'] ?? $_GET['format'] ?? 'csv');
[$desde, $hasta, $etiqueta] = go_export_period($_POST + $_GET);

$where = '1=1'; $params = []; $filtros = [$etiqueta];

$dir = (string)($_POST['dir'] ?? $_GET['dir'] ?? '');
if (isset(go_direcciones_factura()[$dir])) {
    $where .= ' AND f.direccion = ?'; $params[] = $dir;
    $filtros[] = go_direcciones_factura()[$dir]['label'];
}
$est = (string)($_POST['est'] ?? $_GET['est'] ?? '');
if (isset(go_estados_factura()[$est])) {
    $where .= ' AND f.estado = ?'; $params[] = $est;
    $filtros[] = 'Estado: ' . go_estados_factura()[$est]['label'];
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
                     FROM go_facturas f
                     LEFT JOIN clients c ON c.id = f.client_id
                     LEFT JOIN go_proveedores p ON p.id = f.proveedor_id
                     WHERE $where ORDER BY f.fecha DESC, f.id DESC");
$st->execute($params);

$dirs = go_direcciones_factura();
$ests = go_estados_factura();
$fps  = go_formas_pago();
$cps  = go_condiciones_pago();

$rows = array_map(function ($r) use ($dirs, $ests, $fps, $cps) {
    return [
        $r['numero'],
        $dirs[$r['direccion']]['label'] ?? $r['direccion'],
        $r['direccion'] === 'emitida' ? (string)($r['cliente'] ?? '—') : (string)($r['proveedor'] ?? '—'),
        $r['obra_id'] ? go_obra_label((int)$r['obra_id']) : '—',
        (string)($r['concepto'] ?? ''),
        go_money($r['base']),
        go_pct($r['iva_pct'], 0),
        go_money($r['iva']),
        go_money($r['total']),
        $fps[$r['forma_pago']]['label'] ?? $r['forma_pago'],
        $r['condicion_pago'] ? ($cps[$r['condicion_pago']]['label'] ?? $r['condicion_pago']) : '—',
        $ests[$r['estado']]['label'] ?? $r['estado'],
        go_date_es($r['fecha']),
        $r['vencimiento'] ? go_date_es($r['vencimiento']) : '—',
    ];
}, $st->fetchAll(PDO::FETCH_ASSOC));

go_export_emit($fmt, 'facturas_' . $etiqueta,
    ['Nº', 'Dirección', 'Cliente / Proveedor', 'Obra', 'Concepto', 'Base', 'IVA %', 'IVA', 'Total', 'Forma de pago', 'Condición', 'Estado', 'Fecha', 'Vencimiento'],
    $rows, ['title' => 'Facturación', 'filters' => implode(' · ', $filtros), 'orientation' => 'landscape']);
return;
