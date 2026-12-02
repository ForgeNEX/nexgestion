<?php
/**
 * Exporta el análisis de inventario (CSV / Excel / PDF) para el periodo elegido.
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__, 2) . '/proveedores/includes/export_helper.php';

$guard = inventario_action_bootstrap(__FILE__, ['inventario_analisis.exportar'], ['POST']);
if (!$guard['ok']) return $guard;

$periodo = (int)($_POST['periodo'] ?? 30);
if (!in_array($periodo, [7, 30, 90, 180, 365], true)) $periodo = 30;
$formato    = strtolower(trim($_POST['formato'] ?? 'csv'));
$fechaDesde = date('Y-m-d', strtotime("-{$periodo} days"));

try {
    $st = $pdo->prepare(
        "SELECT p.nombre, p.codigo, p.categoria,
                COALESCE(s.stock_actual, 0) AS stock_actual,
                SUM(CASE WHEN m.tipo='entrada' THEN m.cantidad ELSE 0 END) AS total_entradas,
                SUM(CASE WHEN m.tipo='salida'  THEN m.cantidad ELSE 0 END) AS total_salidas,
                SUM(CASE WHEN m.tipo='ajuste'  THEN m.cantidad ELSE 0 END) AS total_ajustes,
                COUNT(*) AS total_movimientos
         FROM inv_movimientos m
         JOIN prov_productos p ON p.id = m.producto_id
         LEFT JOIN inv_stock s ON s.producto_id = p.id
         WHERE m.created_at >= ?
         GROUP BY p.id, p.nombre, p.codigo, p.categoria, s.stock_actual
         ORDER BY total_movimientos DESC
         LIMIT 5000"
    );
    $st->execute([$fechaDesde]);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al exportar el análisis.'];
}

$filas = [];
foreach ($rows as $r) {
    $filas[] = [
        $r['nombre'],
        $r['codigo'] ?? '',
        $r['categoria'] ?? '',
        number_format((float)$r['stock_actual'], 2, ',', '.'),
        number_format((float)$r['total_entradas'], 2, ',', '.'),
        number_format((float)$r['total_salidas'], 2, ',', '.'),
        number_format((float)$r['total_ajustes'], 2, ',', '.'),
        (int)$r['total_movimientos'],
    ];
}

nx_export_emit($formato, 'Inventario · Análisis de movimientos',
    ['Producto', 'Código', 'Categoría', 'Stock actual', 'Entradas', 'Salidas', 'Ajustes', 'Movimientos'],
    $filas, 'inventario_analisis', 'Últimos ' . $periodo . ' días (desde ' . $fechaDesde . ')');
