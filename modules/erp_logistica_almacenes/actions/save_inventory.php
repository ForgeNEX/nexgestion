<?php
require_once __DIR__ . '/_guard.php';
$guard = erp_logistica_almacenes_action_bootstrap(__FILE__, ['erp_log_alm_inventario.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';

erp_warehouse_ensure_schema($pdo);

$warehouseId = (int) ($_POST['warehouse_id'] ?? 0);
$productId = (int) ($_POST['product_id'] ?? 0);
$countedQuantity = $_POST['counted_quantity'] ?? '';
$notes = trim((string) ($_POST['notes'] ?? ''));
$currentUserId = (int) ($_SESSION['user_id'] ?? 0);

if ($warehouseId <= 0 || $productId <= 0) {
    return ['ok' => false, 'error' => 'Almacén y producto son obligatorios.'];
}

try {
    $pdo->beginTransaction();
    $delta = erp_warehouse_apply_inventory_count($pdo, $warehouseId, $productId, $countedQuantity, $notes, $currentUserId);
    $pdo->commit();
    return ['ok' => true, 'message' => 'Conteo registrado. Ajuste aplicado: ' . number_format($delta, 2, ',', '.')];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('ERP almacenes save_inventory: ' . $e->getMessage());
    return ['ok' => false, 'error' => $e->getMessage() ?: 'No se pudo registrar el conteo.'];
}
