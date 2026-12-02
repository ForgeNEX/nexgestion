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
$concept = trim((string) ($_POST['concept'] ?? ''));
$minutes = (int) ($_POST['minutes'] ?? 0);
$isPublic = isset($_POST['is_public']) ? 1 : 0;

if ($orderId <= 0 || $laborId <= 0 || $concept === '' || $minutes <= 0) {
    return ['ok' => false, 'error' => 'Concepto, minutos y orden son obligatorios.'];
}

try {
    $stmt = $pdo->prepare('UPDATE mod_tr_labor_entries SET concept = ?, minutes = ?, is_public = ? WHERE id = ? AND work_order_id = ?');
    $stmt->execute([$concept, $minutes, $isPublic, $laborId, $orderId]);
    if ($stmt->rowCount() < 1) {
        return ['ok' => false, 'error' => 'No se encontró la línea de mano de obra a actualizar.'];
    }
    return ['ok' => true, 'message' => 'Mano de obra actualizada.'];
} catch (Throwable $e) {
    error_log('update_labor taller_reparaciones: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo actualizar la mano de obra.'];
}
