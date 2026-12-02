<?php
/** facp_export · Export de facturas de proveedor (recibidas) con filtros y periodo. */

require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_facturas_proveedor.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';
require_once __DIR__ . '/../includes/export.php';

$fmt = (string)($_POST['format'] ?? $_GET['format'] ?? 'csv');
[$desde, $hasta, $periodo] = hue_export_period($_POST + $_GET);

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
                       FROM hue_facturas f
                       LEFT JOIN hue_proveedores p ON p.id = f.proveedor_id
                       LEFT JOIN hue_pedidos pe ON pe.id = f.pedido_id
                      WHERE $where ORDER BY date(f.fecha) DESC, f.id DESC");
$st->execute($params);
$rows = array_map(fn($r) => [
    $r['numero'],
    $r['proveedor'] ?: '—',
    hue_obra_label((int)$r['obra_id']) ?: 'Sin obra',
    $r['pedido_numero'] ?: '',
    number_format((float)$r['base'], 2, ',', '.') . ' €',
    number_format((float)$r['iva'], 2, ',', '.') . ' € (' . number_format((float)$r['iva_pct'], 0) . '%)',
    number_format((float)$r['total'], 2, ',', '.') . ' €',
    hue_condiciones_pago()[$r['condicion_pago']]['label'] ?? ($r['condicion_pago'] ?: ''),
    hue_date_es($r['fecha']),
    hue_date_es($r['vencimiento']),
    hue_estados_factura()[$r['estado']]['label'] ?? $r['estado'],
    $r['pagada_at'] ? hue_date_es(substr((string)$r['pagada_at'], 0, 10)) : '',
], $st->fetchAll());

hue_export_emit($fmt, 'facturas_proveedor', ['Nº factura', 'Proveedor', 'Obra', 'Pedido', 'Base', 'IVA', 'Total', 'Condición de pago', 'Fecha', 'Vencimiento', 'Estado', 'Pagada'], $rows,
    ['title' => 'Facturas de proveedor · ' . $periodo, 'orientation' => 'landscape']);
return;
