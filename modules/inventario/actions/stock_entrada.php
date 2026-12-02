<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../includes/alert_helper.php';

$guard = inventario_action_bootstrap(__FILE__, ['inventario_panel.editar'], ['POST']);
if (!$guard['ok']) return $guard;

$productoId = (int)($_POST['producto_id'] ?? 0);
$cantidad   = (float)str_replace(',', '.', $_POST['cantidad'] ?? 0);
$motivo     = trim($_POST['motivo'] ?? 'compra');
$pedidoId   = (int)($_POST['pedido_id'] ?? 0);
$notas      = trim($_POST['notas'] ?? '');
$userId     = (int)($guard['user_id'] ?? 0);

$motivosPermitidos = ['compra','devolucion_cliente','ajuste_positivo','inventario_inicial','traslado','otro'];

if ($productoId <= 0)  return ['ok' => false, 'error' => 'Producto no válido.'];
if ($cantidad  <= 0)   return ['ok' => false, 'error' => 'La cantidad debe ser mayor que cero.'];
if (!in_array($motivo, $motivosPermitidos, true)) $motivo = 'otro';

try {
    $pdo->beginTransaction();

    // Obtener o crear registro de stock
    $st = $pdo->prepare('SELECT id, stock_actual FROM inv_stock WHERE producto_id = ?');
    $st->execute([$productoId]);
    $stockRow = $st->fetch(PDO::FETCH_ASSOC);

    if ($stockRow) {
        // Incremento relativo: seguro frente a escrituras concurrentes
        $pdo->prepare('UPDATE inv_stock SET stock_actual = stock_actual + ?, updated_at = ? WHERE id = ?')
            ->execute([$cantidad, date('Y-m-d H:i:s'), (int)$stockRow['id']]);
        $st = $pdo->prepare('SELECT stock_actual FROM inv_stock WHERE id = ?');
        $st->execute([(int)$stockRow['id']]);
        $nuevo = (float)$st->fetchColumn();
    } else {
        $nuevo = $cantidad;
        $pdo->prepare('INSERT INTO inv_stock (producto_id, stock_actual, stock_minimo, updated_at) VALUES (?,?,?,?)')
            ->execute([$productoId, $nuevo, 0, date('Y-m-d H:i:s')]);
    }

    $pdo->prepare('INSERT INTO inv_movimientos (producto_id, tipo, cantidad, stock_resultante, motivo, pedido_id, user_id, notas, created_at) VALUES (?,?,?,?,?,?,?,?,?)')
        ->execute([$productoId, 'entrada', $cantidad, $nuevo, $motivo, $pedidoId > 0 ? $pedidoId : null, $userId ?: null, $notas ?: null, date('Y-m-d H:i:s')]);

    $pdo->commit();

    $cfg = inv_get_config($pdo);
    inv_check_y_disparar_alerta($productoId, $pdo, $cfg);

    return ['ok' => true, 'message' => 'Entrada de ' . number_format($cantidad, 2, ',', '.') . ' unidades registrada. Stock: ' . number_format($nuevo, 2, ',', '.')];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    return ['ok' => false, 'error' => 'Error al registrar la entrada.'];
}
