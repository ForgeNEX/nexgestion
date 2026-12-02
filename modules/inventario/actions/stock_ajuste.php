<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../includes/alert_helper.php';

$guard = inventario_action_bootstrap(__FILE__, ['inventario_panel.editar'], ['POST']);
if (!$guard['ok']) return $guard;

$productoId   = (int)($_POST['producto_id'] ?? 0);
$stockNuevo   = (float)str_replace(',', '.', $_POST['stock_nuevo'] ?? -1);
$motivo       = trim($_POST['motivo'] ?? 'recuento');
$notas        = trim($_POST['notas'] ?? '');
$userId       = (int)($guard['user_id'] ?? 0);

$motivosPermitidos = ['recuento','correccion_error','perdida','rotura','otro'];

if ($productoId <= 0)   return ['ok' => false, 'error' => 'Producto no válido.'];
if ($stockNuevo < 0)    return ['ok' => false, 'error' => 'El stock nuevo no puede ser negativo.'];
if (!in_array($motivo, $motivosPermitidos, true)) $motivo = 'otro';

try {
    $st = $pdo->prepare('SELECT id, stock_actual FROM inv_stock WHERE producto_id = ?');
    $st->execute([$productoId]);
    $stockRow = $st->fetch(PDO::FETCH_ASSOC);

    $pdo->beginTransaction();

    if ($stockRow) {
        $diferencia = $stockNuevo - (float)$stockRow['stock_actual'];
        $pdo->prepare('UPDATE inv_stock SET stock_actual = ?, updated_at = ? WHERE id = ?')
            ->execute([$stockNuevo, date('Y-m-d H:i:s'), (int)$stockRow['id']]);
    } else {
        $diferencia = $stockNuevo;
        $pdo->prepare('INSERT INTO inv_stock (producto_id, stock_actual, stock_minimo, updated_at) VALUES (?,?,?,?)')
            ->execute([$productoId, $stockNuevo, 0, date('Y-m-d H:i:s')]);
    }

    // Se guarda la diferencia con signo para no perder la dirección del ajuste
    $pdo->prepare('INSERT INTO inv_movimientos (producto_id, tipo, cantidad, stock_resultante, motivo, user_id, notas, created_at) VALUES (?,?,?,?,?,?,?,?)')
        ->execute([$productoId, 'ajuste', $diferencia, $stockNuevo, $motivo, $userId ?: null, $notas ?: null, date('Y-m-d H:i:s')]);

    $pdo->commit();

    $cfg = inv_get_config($pdo);
    inv_check_y_disparar_alerta($productoId, $pdo, $cfg);

    return ['ok' => true, 'message' => 'Ajuste registrado. Nuevo stock: ' . number_format($stockNuevo, 2, ',', '.')];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    return ['ok' => false, 'error' => 'Error al registrar el ajuste.'];
}
