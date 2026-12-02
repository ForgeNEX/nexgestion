<?php
require_once __DIR__ . '/_guard.php';
$guard = erp_logistica_ventas_action_bootstrap(__FILE__, ['erp_log_ventas_devoluciones.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';

erp_sales_ensure_schema($pdo);

$orderLineId = (int) ($_POST['order_line_id'] ?? 0);
$warehouseId = (int) ($_POST['warehouse_id'] ?? 0);
$quantity = $_POST['quantity'] ?? 0;
$status = trim((string) ($_POST['status'] ?? 'requested'));
$reasonCode = trim((string) ($_POST['reason_code'] ?? 'general'));
$notes = trim((string) ($_POST['notes'] ?? ''));
$currentUserId = (int) ($_SESSION['user_id'] ?? 0);

if ($orderLineId <= 0 || !is_numeric($quantity) || (float) $quantity <= 0) {
    return ['ok' => false, 'error' => 'Línea y cantidad son obligatorios.'];
}

try {
    $pdo->beginTransaction();
    $result = erp_sales_create_return($pdo, $orderLineId, $warehouseId, $quantity, $status, $reasonCode, $notes, $currentUserId);
    $pdo->commit();
    return ['ok' => true, 'message' => 'Devolución ' . $result['return_number'] . ' registrada correctamente.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('ERP ventas save_return: ' . $e->getMessage());
    return ['ok' => false, 'error' => $e->getMessage() ?: 'No se pudo registrar la devolución.'];
}
