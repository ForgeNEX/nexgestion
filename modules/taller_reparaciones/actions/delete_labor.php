<?php
require_once __DIR__ . '/_guard.php';
$guard = taller_reparaciones_action_bootstrap(__FILE__, ['tr_orden.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/settings.php';

$orderId = (int) ($_POST['work_order_id'] ?? 0);
$laborId = (int) ($_POST['labor_id'] ?? 0);

if ($orderId <= 0 || $laborId <= 0) {
    return ['ok' => false, 'error' => 'Línea u orden inválida.'];
}

try {
    $stmt = $pdo->prepare('DELETE FROM mod_tr_labor_entries WHERE id = ? AND work_order_id = ?');
    $stmt->execute([$laborId, $orderId]);
    if ($stmt->rowCount() < 1) {
        return ['ok' => false, 'error' => 'No se encontró la línea de mano de obra a eliminar.'];
    }
    return ['ok' => true, 'message' => 'Mano de obra eliminada.'];
} catch (Throwable $e) {
    error_log('delete_labor taller_reparaciones: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar la mano de obra.'];
}
