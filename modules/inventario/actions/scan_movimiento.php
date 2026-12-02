<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../includes/alert_helper.php';

$guard = inventario_action_bootstrap(__FILE__, ['inventario_escanear.editar'], ['POST']);
if (!$guard['ok']) return $guard;

$productoId    = (int)($_POST['producto_id'] ?? 0);
$tipo          = trim($_POST['tipo'] ?? '');
$cantidad      = (float)str_replace(',', '.', $_POST['cantidad'] ?? 0);
$sesion        = trim($_POST['sesion_escaneo'] ?? '');
$pedidoId      = (int)($_POST['pedido_id'] ?? 0);
$notas         = trim($_POST['notas'] ?? '');
$userId        = (int)($guard['user_id'] ?? 0);

if ($productoId <= 0)               return ['ok' => false, 'error' => 'Producto no válido.'];
if (!in_array($tipo, ['entrada','salida'], true)) return ['ok' => false, 'error' => 'Tipo de movimiento no válido.'];
if ($cantidad  <= 0)                return ['ok' => false, 'error' => 'La cantidad debe ser mayor que cero.'];
if ($sesion === '')                  $sesion = 'scan-' . date('YmdHis');

try {
    $pdo->beginTransaction();

    if ($tipo === 'salida') {
        // Decremento condicional atómico (misma guarda que stock_salida)
        $st = $pdo->prepare('UPDATE inv_stock SET stock_actual = stock_actual - ?, updated_at = ? WHERE producto_id = ? AND stock_actual >= ?');
        $st->execute([$cantidad, date('Y-m-d H:i:s'), $productoId, $cantidad]);
        if ($st->rowCount() === 0) {
            $pdo->rollBack();
            $st = $pdo->prepare('SELECT stock_actual FROM inv_stock WHERE producto_id = ?');
            $st->execute([$productoId]);
            $actual = $st->fetchColumn();
            if ($actual === false) return ['ok' => false, 'error' => 'Sin stock registrado para este producto.'];
            return ['ok' => false, 'error' => 'Stock insuficiente. Disponible: ' . number_format((float)$actual, 2, ',', '.')];
        }
    } else {
        $st = $pdo->prepare('UPDATE inv_stock SET stock_actual = stock_actual + ?, updated_at = ? WHERE producto_id = ?');
        $st->execute([$cantidad, date('Y-m-d H:i:s'), $productoId]);
        if ($st->rowCount() === 0) {
            $pdo->prepare('INSERT INTO inv_stock (producto_id, stock_actual, stock_minimo, updated_at) VALUES (?,?,?,?)')
                ->execute([$productoId, $cantidad, 0, date('Y-m-d H:i:s')]);
        }
    }

    $st = $pdo->prepare('SELECT stock_actual FROM inv_stock WHERE producto_id = ?');
    $st->execute([$productoId]);
    $nuevo = (float)$st->fetchColumn();

    $motivo = ($tipo === 'entrada') ? 'compra' : 'venta';
    $pdo->prepare('INSERT INTO inv_movimientos (producto_id, tipo, cantidad, stock_resultante, motivo, pedido_id, sesion_escaneo, user_id, notas, created_at) VALUES (?,?,?,?,?,?,?,?,?,?)')
        ->execute([$productoId, $tipo, $cantidad, $nuevo, $motivo, $pedidoId > 0 ? $pedidoId : null, $sesion, $userId ?: null, $notas ?: null, date('Y-m-d H:i:s')]);

    $pdo->commit();

    $cfg = inv_get_config($pdo);
    inv_check_y_disparar_alerta($productoId, $pdo, $cfg);

    return ['ok' => true, 'stock_nuevo' => $nuevo, 'message' => ucfirst($tipo) . ' de ' . number_format($cantidad, 2, ',', '.') . ' registrada.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    return ['ok' => false, 'error' => 'Error al registrar el movimiento.'];
}
