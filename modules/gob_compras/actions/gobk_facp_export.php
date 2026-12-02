<?php
/** facp_export · Export de facturas de proveedor (recibidas) con filtros y periodo. */

require_once __DIR__ . '/_guard.php';
$__guard = gob_compras_action_bootstrap(__FILE__, ['gobk_facturas_proveedor.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];


// ── Degradación obligatoria: gob_facturas pertenece a gob_finanzas ───────────
// El botón va oculto en la vista; aquí se repite el probe server-side.
if (!gob_table_exists($pdo, 'gob_facturas')) {
    return ['ok' => false, 'type' => 'warning',
            'msg' => 'Las facturas de proveedor se registran en gob_facturas, tabla del módulo Control financiero (gob_finanzas), que no está instalado.'];
}

$fmt = (string)($_POST['format'] ?? $_GET['format'] ?? 'csv');
[$desde, $hasta, $periodo] = gob_export_period($_POST + $_GET);

$where = "f.direccion = 'recibida'"; $params = [];
if ($desde !== null) { $where .= ' AND date(f.fecha) >= date(?)'; $params[] = $desde; }
if ($hasta !== null) { $where .= ' AND date(f.fecha) <= date(?)'; $params[] = $hasta; }
$q = trim((string)($_POST['q'] ?? $_GET['q'] ?? ''));
if ($q !== '') { $where .= ' AND (f.numero LIKE ? OR p.nombre LIKE ? OR f.concepto LIKE ?)'; $params[] = "%$q%"; $params[] = "%$q%"; $params[] = "%$q%"; }
$est = (string)($_POST['est'] ?? $_GET['est'] ?? '');
if ($est !== '') { $where .= ' AND f.estado = ?'; $params[] = $est; }
$prov = (int)($_POST['prov'] ?? $_GET['prov'] ?? 0);
if ($prov > 0) { $where .= ' AND f.proveedor_id = ?'; $params[] = $prov; }

$st = $pdo->prepare("SELECT f.*, p.nombre AS proveedor, pe.numero AS pedido_numero
                       FROM gob_facturas f
                       LEFT JOIN gob_proveedores p ON p.id = f.proveedor_id
                       LEFT JOIN gob_pedidos pe ON pe.id = f.pedido_id
                      WHERE $where ORDER BY date(f.fecha) DESC, f.id DESC");
$st->execute($params);
$rows = array_map(fn($r) => [
    $r['numero'],
    $r['proveedor'] ?: '—',
    gob_obra_label((int)$r['obra_id']) ?: 'Sin obra',
    $r['pedido_numero'] ?: '',
    number_format((float)$r['base'], 2, ',', '.') . ' €',
    number_format((float)$r['iva'], 2, ',', '.') . ' € (' . number_format((float)$r['iva_pct'], 0) . '%)',
    number_format((float)$r['total'], 2, ',', '.') . ' €',
    gobk_condiciones_pago()[$r['condicion_pago']]['label'] ?? ($r['condicion_pago'] ?: ''),
    gob_date_es($r['fecha']),
    gob_date_es($r['vencimiento']),
    gobk_estados_factura()[$r['estado']]['label'] ?? $r['estado'],
    $r['pagada_at'] ? gob_date_es(substr((string)$r['pagada_at'], 0, 10)) : '',
], $st->fetchAll());

gob_export_emit($fmt, 'facturas_proveedor', ['Nº factura', 'Proveedor', 'Obra', 'Pedido', 'Base', 'IVA', 'Total', 'Condición de pago', 'Fecha', 'Vencimiento', 'Estado', 'Pagada'], $rows,
    ['title' => 'Facturas de proveedor · ' . $periodo, 'orientation' => 'landscape']);
return;
