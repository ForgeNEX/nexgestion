<?php
require_once __DIR__ . '/_guard.php';
$guard = taller_reparaciones_action_bootstrap(__FILE__, ['tr_orden.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/settings.php';

$orderId = (int) ($_POST['work_order_id'] ?? 0);
$partId = (int) ($_POST['part_id'] ?? 0);

if ($orderId <= 0 || $partId <= 0) {
    return ['ok' => false, 'error' => 'Pieza u orden inválida.'];
}

try {
    $stmt = $pdo->prepare('DELETE FROM mod_tr_parts_used WHERE id = ? AND work_order_id = ?');
    $stmt->execute([$partId, $orderId]);
    if ($stmt->rowCount() < 1) {
        return ['ok' => false, 'error' => 'No se encontró la pieza a eliminar.'];
    }
    return ['ok' => true, 'message' => 'Pieza eliminada.'];
} catch (Throwable $e) {
    error_log('delete_part taller_reparaciones: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar la pieza.'];
}
