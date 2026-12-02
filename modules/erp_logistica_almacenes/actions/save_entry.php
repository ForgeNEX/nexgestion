<?php
require_once __DIR__ . '/_guard.php';
$guard = erp_logistica_almacenes_action_bootstrap(__FILE__, ['erp_log_alm_entradas.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';

erp_warehouse_ensure_schema($pdo);

$warehouseId = (int) ($_POST['warehouse_id'] ?? 0);
$locationId = (int) ($_POST['location_id'] ?? 0);
$productId = (int) ($_POST['product_id'] ?? 0);
$quantity = $_POST['quantity'] ?? '';
$notes = trim((string) ($_POST['notes'] ?? ''));
$currentUserId = (int) ($_SESSION['user_id'] ?? 0);

if ($warehouseId <= 0 || $productId <= 0 || $quantity <= 0) {
    return ['ok' => false, 'error' => 'Almacén, producto y cantidad son obligatorios.'];
}

try {
    $pdo->beginTransaction();
    erp_warehouse_apply_entry($pdo, $warehouseId, $productId, $quantity, $notes, $currentUserId);
    if ($locationId > 0) {
        erp_warehouse_putaway_to_location($pdo, $warehouseId, $locationId, $productId, $quantity, $notes, $currentUserId);
    }
    $pdo->commit();
    return ['ok' => true, 'message' => 'Entrada registrada correctamente.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('ERP almacenes save_entry: ' . $e->getMessage());
    return ['ok' => false, 'error' => $e->getMessage() ?: 'No se pudo registrar la entrada.'];
}
