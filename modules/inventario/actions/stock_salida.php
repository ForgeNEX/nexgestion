<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../includes/alert_helper.php';

$guard = inventario_action_bootstrap(__FILE__, ['inventario_panel.editar'], ['POST']);
if (!$guard['ok']) return $guard;

$productoId = (int)($_POST['producto_id'] ?? 0);
$cantidad   = (float)str_replace(',', '.', $_POST['cantidad'] ?? 0);
$motivo     = trim($_POST['motivo'] ?? 'venta');
$notas      = trim($_POST['notas'] ?? '');
$userId     = (int)($guard['user_id'] ?? 0);

$motivosPermitidos = ['venta','merma','devolucion_proveedor','ajuste_negativo','traslado','caducidad','otro'];

if ($productoId <= 0) return ['ok' => false, 'error' => 'Producto no válido.'];
if ($cantidad  <= 0)  return ['ok' => false, 'error' => 'La cantidad debe ser mayor que cero.'];
if (!in_array($motivo, $motivosPermitidos, true)) $motivo = 'otro';

try {
    $pdo->beginTransaction();

    // Decremento condicional atómico: evita vender dos veces el mismo stock
    // si llegan dos peticiones simultáneas (la guarda está en el propio UPDATE).
    $st = $pdo->prepare('UPDATE inv_stock SET stock_actual = stock_actual - ?, updated_at = ? WHERE producto_id = ? AND stock_actual >= ?');
    $st->execute([$cantidad, date('Y-m-d H:i:s'), $productoId, $cantidad]);

    if ($st->rowCount() === 0) {
        $pdo->rollBack();
        $st = $pdo->prepare('SELECT stock_actual FROM inv_stock WHERE producto_id = ?');
        $st->execute([$productoId]);
        $actual = $st->fetchColumn();
        if ($actual === false) return ['ok' => false, 'error' => 'Este producto no tiene stock registrado.'];
        return ['ok' => false, 'error' => 'Stock insuficiente. Disponible: ' . number_format((float)$actual, 2, ',', '.') . '.'];
    }

    $st = $pdo->prepare('SELECT stock_actual FROM inv_stock WHERE producto_id = ?');
    $st->execute([$productoId]);
    $nuevo = (float)$st->fetchColumn();

    $pdo->prepare('INSERT INTO inv_movimientos (producto_id, tipo, cantidad, stock_resultante, motivo, user_id, notas, created_at) VALUES (?,?,?,?,?,?,?,?)')
        ->execute([$productoId, 'salida', $cantidad, $nuevo, $motivo, $userId ?: null, $notas ?: null, date('Y-m-d H:i:s')]);

    $pdo->commit();

    $cfg = inv_get_config($pdo);
    inv_check_y_disparar_alerta($productoId, $pdo, $cfg);

    return ['ok' => true, 'message' => 'Salida de ' . number_format($cantidad, 2, ',', '.') . ' unidades registrada. Stock: ' . number_format($nuevo, 2, ',', '.')];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    return ['ok' => false, 'error' => 'Error al registrar la salida.'];
}
