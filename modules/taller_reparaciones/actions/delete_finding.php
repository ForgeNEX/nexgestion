<?php

require_once __DIR__ . '/_guard.php';
$guard = taller_reparaciones_action_bootstrap(__FILE__, ['tr_orden.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

require_once __DIR__ . '/../../../db.php';

$orderId = (int) ($_POST['work_order_id'] ?? 0);
$findingId = (int) ($_POST['finding_id'] ?? 0);

if ($orderId <= 0 || $findingId <= 0) {
    return ['ok' => false, 'error' => 'Incidencia u orden inválida.'];
}

try {
    $orderStmt = $pdo->prepare('SELECT status FROM mod_tr_work_orders WHERE id = ? LIMIT 1');
    $orderStmt->execute([$orderId]);
    $orderStatus = $orderStmt->fetchColumn();
    if ($orderStatus === false) {
        return ['ok' => false, 'error' => 'No se encontró la orden.'];
    }
    if ((string) $orderStatus === 'entregado') {
        return ['ok' => false, 'error' => 'Una orden entregada no admite eliminar incidencias.'];
    }

    $stmt = $pdo->prepare('DELETE FROM mod_tr_work_order_findings WHERE id = ? AND work_order_id = ?');
    $stmt->execute([$findingId, $orderId]);
    if ($stmt->rowCount() < 1) {
        return ['ok' => false, 'error' => 'No se encontró la incidencia a eliminar.'];
    }
    return ['ok' => true, 'message' => 'Incidencia técnica eliminada.'];
} catch (Throwable $e) {
    error_log('delete_finding taller_reparaciones: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar la incidencia técnica.'];
}
