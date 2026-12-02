<?php
require_once __DIR__ . '/_guard.php';
$guard = erp_logistica_almacenes_action_bootstrap(__FILE__, ['erp_log_alm_reubicaciones.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';

erp_warehouse_ensure_schema($pdo);

$warehouseId = (int) ($_POST['warehouse_id'] ?? 0);
$sourceLocationId = (int) ($_POST['source_location_id'] ?? 0);
$targetLocationId = (int) ($_POST['target_location_id'] ?? 0);
$productId = (int) ($_POST['product_id'] ?? 0);
$quantity = $_POST['quantity'] ?? '';
$notes = trim((string) ($_POST['notes'] ?? ''));
$currentUserId = (int) ($_SESSION['user_id'] ?? 0);

try {
    $pdo->beginTransaction();
    erp_warehouse_apply_relocation($pdo, $warehouseId, $sourceLocationId, $targetLocationId, $productId, $quantity, $notes, $currentUserId);
    $pdo->commit();
    return ['ok' => true, 'message' => 'Reubicación registrada correctamente.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('ERP almacenes save_relocation: ' . $e->getMessage());
    return ['ok' => false, 'error' => $e->getMessage() ?: 'No se pudo registrar la reubicación.'];
}
