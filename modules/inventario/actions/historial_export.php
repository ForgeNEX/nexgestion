<?php
/**
 * Exporta el historial de movimientos (CSV / Excel / PDF) respetando los
 * filtros activos y el periodo elegido en el panel de exportación.
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__, 2) . '/proveedores/includes/export_helper.php';

$guard = inventario_action_bootstrap(__FILE__, ['inventario_historial.exportar'], ['POST']);
if (!$guard['ok']) return $guard;

$formato = strtolower(trim($_POST['formato'] ?? 'csv'));
$search  = trim($_POST['search'] ?? '');
$tipo    = trim($_POST['tipo'] ?? '');
$fProd   = (int)($_POST['producto_id'] ?? 0);
$fUser   = (int)($_POST['user_id'] ?? 0);
$fPedido = (int)($_POST['pedido_id'] ?? 0);

[$fechaDesde, $fechaHasta] = nx_export_periodo($_POST, trim($_POST['fecha_desde'] ?? ''), trim($_POST['fecha_hasta'] ?? ''));

$where  = [];
$params = [];
if ($search !== '')     { $like = "%{$search}%"; $where[] = '(p.nombre LIKE ? OR p.codigo LIKE ?)'; array_push($params, $like, $like); }
if (in_array($tipo, ['entrada', 'salida', 'ajuste'], true)) { $where[] = 'm.tipo = ?'; $params[] = $tipo; }
if ($fechaDesde !== '') { $where[] = 'm.created_at >= ?'; $params[] = $fechaDesde . ' 00:00:00'; }
if ($fechaHasta !== '') { $where[] = 'm.created_at <= ?'; $params[] = $fechaHasta . ' 23:59:59'; }
if ($fProd > 0)         { $where[] = 'm.producto_id = ?'; $params[] = $fProd; }
if ($fUser > 0)         { $where[] = 'm.user_id = ?'; $params[] = $fUser; }
if ($fPedido > 0)       { $where[] = 'm.pedido_id = ?'; $params[] = $fPedido; }
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

try {
    $st = $pdo->prepare(
        "SELECT m.created_at, m.tipo, m.cantidad, m.stock_resultante, m.motivo, m.notas, m.user_id,
                p.nombre AS prod_nombre, p.codigo,
                ped.numero_pedido, pv.nombre AS prov_nombre
         FROM inv_movimientos m
         JOIN prov_productos p ON p.id = m.producto_id
         LEFT JOIN prov_pedidos ped ON ped.id = m.pedido_id
         LEFT JOIN prov_proveedores pv ON pv.id = m.proveedor_id
         {$whereSql}
         ORDER BY m.created_at DESC, m.id DESC
         LIMIT 20000"
    );
    $st->execute($params);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al exportar el historial.'];
}

$tipoLabel = ['entrada' => 'Entrada', 'salida' => 'Salida', 'ajuste' => 'Ajuste'];
$filas = [];
foreach ($rows as $r) {
    $filas[] = [
        substr((string)$r['created_at'], 0, 16),
        $tipoLabel[$r['tipo']] ?? $r['tipo'],
        $r['prod_nombre'],
        $r['codigo'] ?? '',
        number_format((float)$r['cantidad'], 2, ',', '.'),
        number_format((float)$r['stock_resultante'], 2, ',', '.'),
        $r['motivo'] ?? '',
        $r['numero_pedido'] ?? '',
        $r['prov_nombre'] ?? '',
        $r['user_id'] !== null ? 'Usuario #' . $r['user_id'] : '',
        $r['notas'] ?? '',
    ];
}

$sub = $fechaDesde !== '' || $fechaHasta !== ''
    ? 'Periodo: ' . ($fechaDesde ?: '∞') . ' — ' . ($fechaHasta ?: '∞')
    : 'Todo el histórico';

nx_export_emit($formato, 'Inventario · Historial de movimientos',
    ['Fecha/Hora', 'Tipo', 'Producto', 'Código', 'Cantidad', 'Stock resultante', 'Motivo', 'Pedido', 'Proveedor', 'Usuario', 'Notas'],
    $filas, 'inventario_historial', $sub);
