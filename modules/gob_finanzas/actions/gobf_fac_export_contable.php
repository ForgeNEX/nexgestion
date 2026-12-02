<?php
/**
 * gobf_fac_export_contable · Export CSV "asiento contable" simplificado para
 * importar en programas de contabilidad externos (SAGE/A3/Contasol…). NO se
 * integra ningún formato propietario real: es un CSV con las columnas típicas
 * de un asiento de facturación (fecha, número, cliente/NIF, base, IVA, total)
 * — punto de partida razonable documentado en CHANGELOG.md. Respeta dir/est/q
 * como gobf_fac_export. Usa gob_export_emit y hace return; (no array).
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_finanzas_action_bootstrap(__FILE__, ['gobf_facturas.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

[$desde, $hasta, $etiqueta] = gob_export_period($_POST + $_GET);

$where = '1=1'; $params = [];
$dir = (string)($_POST['dir'] ?? $_GET['dir'] ?? '');
if (isset(gobf_direcciones_factura()[$dir])) {
    $where .= ' AND f.direccion = ?'; $params[] = $dir;
}
$est = (string)($_POST['est'] ?? $_GET['est'] ?? '');
if (isset(gobf_estados_factura()[$est])) {
    $where .= ' AND f.estado = ?'; $params[] = $est;
}
if ($desde) { $where .= ' AND date(f.fecha) >= ?'; $params[] = $desde; }
if ($hasta) { $where .= ' AND date(f.fecha) <= ?'; $params[] = $hasta; }

$st = $pdo->prepare("SELECT f.*, c.name AS cliente, c.nif AS cliente_nif, p.nombre AS proveedor, p.nif AS proveedor_nif
                     FROM gob_facturas f
                     LEFT JOIN clients c ON c.id = f.client_id
                     LEFT JOIN gob_proveedores p ON p.id = f.proveedor_id
                     WHERE $where ORDER BY f.fecha, f.id");
try {
    $st->execute($params);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    // Alguna instalación de clients/gob_proveedores puede no tener columna nif: degradar sin ella.
    $st = $pdo->prepare("SELECT f.*, c.name AS cliente, p.nombre AS proveedor
                         FROM gob_facturas f
                         LEFT JOIN clients c ON c.id = f.client_id
                         LEFT JOIN gob_proveedores p ON p.id = f.proveedor_id
                         WHERE $where ORDER BY f.fecha, f.id");
    $st->execute($params);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
}

$out = array_map(function ($r) {
    $tercero = $r['direccion'] === 'emitida' ? (string)($r['cliente'] ?? '') : (string)($r['proveedor'] ?? '');
    $nif     = (string)($r['cliente_nif'] ?? $r['proveedor_nif'] ?? '');
    return [
        $r['fecha'],
        $r['numero'],
        $tercero,
        $nif,
        number_format((float)$r['base'], 2, ',', ''),
        number_format((float)$r['iva_pct'], 2, ',', ''),
        number_format((float)$r['iva'], 2, ',', ''),
        number_format((float)$r['total'], 2, ',', ''),
        $r['direccion'] === 'emitida' ? 'Venta' : 'Compra',
    ];
}, $rows);

gob_export_emit('csv', 'asiento_contable_' . $etiqueta,
    ['Fecha', 'Nº factura', 'Cliente/Proveedor', 'NIF', 'Base imponible', 'IVA %', 'Cuota IVA', 'Total', 'Tipo'],
    $out, ['title' => 'Export contable']);
return;
