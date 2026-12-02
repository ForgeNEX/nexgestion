<?php
require_once __DIR__ . '/_guard.php';
$guard = erp_logistica_almacenes_action_bootstrap(__FILE__, ['erp_log_alm_transferencias.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';

erp_warehouse_ensure_schema($pdo);

$sourceWarehouseId = (int) ($_POST['source_warehouse_id'] ?? 0);
$targetWarehouseId = (int) ($_POST['target_warehouse_id'] ?? 0);
$productId = (int) ($_POST['product_id'] ?? 0);
$quantity = $_POST['quantity'] ?? '';
$notes = trim((string) ($_POST['notes'] ?? ''));
$currentUserId = (int) ($_SESSION['user_id'] ?? 0);

if ($sourceWarehouseId <= 0 || $targetWarehouseId <= 0 || $productId <= 0 || $quantity <= 0) {
    return ['ok' => false, 'error' => 'Origen, destino, producto y cantidad son obligatorios.'];
}

try {
    erp_warehouse_apply_transfer($pdo, $sourceWarehouseId, $targetWarehouseId, $productId, $quantity, $notes, $currentUserId);
    return ['ok' => true, 'message' => 'Transferencia registrada correctamente.'];
} catch (Throwable $e) {
    error_log('ERP almacenes save_transfer: ' . $e->getMessage());
    return ['ok' => false, 'error' => $e->getMessage() ?: 'No se pudo registrar la transferencia.'];
}
