<?php
require_once __DIR__ . '/_guard.php';
$guard = taller_reparaciones_action_bootstrap(__FILE__, ['tr_orden.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';

$orderId = (int) ($_POST['work_order_id'] ?? 0);
if ($orderId <= 0) {
    return ['ok' => false, 'error' => 'Orden inválida.'];
}

try {
    $stmt = $pdo->prepare('SELECT id, status FROM mod_tr_work_orders WHERE id = ? LIMIT 1');
    $stmt->execute([$orderId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!is_array($row)) {
        return ['ok' => false, 'error' => 'No se encontró la orden.'];
    }
    if ((string) ($row['status'] ?? '') !== 'entregado') {
        return ['ok' => false, 'error' => 'Solo se pueden borrar órdenes entregadas.'];
    }

    $del = $pdo->prepare('DELETE FROM mod_tr_work_orders WHERE id = ?');
    $del->execute([$orderId]);
    if ((int) $del->rowCount() < 1) {
        return ['ok' => false, 'error' => 'No se pudo borrar la orden.'];
    }

    return ['ok' => true, 'message' => 'Orden entregada eliminada correctamente.'];
} catch (Throwable $e) {
    error_log('delete_order taller_reparaciones: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo borrar la orden.'];
}
