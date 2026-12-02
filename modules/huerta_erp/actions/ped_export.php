<?php
/** ped_export · Export de pedidos (CSV/XLS/PDF) respetando filtros y periodo. */

require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_pedidos.exportar'], ['GET', 'POST']);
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

$where = '1=1'; $params = [];
if ($desde !== null) { $where .= ' AND date(pe.fecha) >= date(?)'; $params[] = $desde; }
if ($hasta !== null) { $where .= ' AND date(pe.fecha) <= date(?)'; $params[] = $hasta; }
$q = trim((string)($_POST['q'] ?? $_GET['q'] ?? ''));
if ($q !== '') { $where .= ' AND (pe.numero LIKE ? OR p.nombre LIKE ?)'; $params[] = "%$q%"; $params[] = "%$q%"; }
$est = (string)($_POST['est'] ?? $_GET['est'] ?? '');
if ($est !== '') { $where .= ' AND pe.estado = ?'; $params[] = $est; }
$prov = (int)($_POST['prov'] ?? $_GET['prov'] ?? 0);
if ($prov > 0) { $where .= ' AND pe.proveedor_id = ?'; $params[] = $prov; }

$st = $pdo->prepare("SELECT pe.*, p.nombre AS proveedor,
                            (SELECT COUNT(*) FROM hue_pedido_lineas l WHERE l.pedido_id = pe.id) AS n_lineas
                       FROM hue_pedidos pe LEFT JOIN hue_proveedores p ON p.id = pe.proveedor_id
                      WHERE $where ORDER BY date(pe.fecha) DESC, pe.id DESC");
$st->execute($params);
$rows = array_map(fn($r) => [
    $r['numero'],
    $r['proveedor'] ?: '—',
    hue_obra_label((int)$r['obra_id']) ?: 'Sin obra',
    $r['origen'] === 'presupuesto' ? 'Desde presupuesto' : 'Manual',
    (int)$r['n_lineas'],
    number_format((float)$r['importe'], 2, ',', '.') . ' €',
    hue_date_es($r['fecha']),
    hue_estados_pedido()[$r['estado']]['label'] ?? $r['estado'],
    $r['recibido_at'] ? hue_date_es(substr((string)$r['recibido_at'], 0, 10)) : '',
], $st->fetchAll());

hue_export_emit($fmt, 'pedidos_compra', ['Nº pedido', 'Proveedor', 'Obra', 'Origen', 'Líneas', 'Importe', 'Fecha', 'Estado', 'Recibido'], $rows,
    ['title' => 'Pedidos de compra · ' . $periodo, 'orientation' => 'landscape']);
return;
