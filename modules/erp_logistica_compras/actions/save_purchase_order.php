<?php
require_once __DIR__ . '/_guard.php';
$guard = erp_logistica_compras_action_bootstrap(__FILE__, ['erp_log_compras_pedidos.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../lib.php';
erp_purchases_ensure_schema($pdo);

$supplierId = (int) ($_POST['supplier_id'] ?? 0);
$warehouseId = (int) ($_POST['warehouse_id'] ?? 0);
$status = trim((string) ($_POST['status'] ?? 'draft'));
$expectedAtRaw = trim((string) ($_POST['expected_at'] ?? ''));
$notes = trim((string) ($_POST['notes'] ?? ''));
$currentUserId = (int) ($_SESSION['user_id'] ?? 0);
$productIds = $_POST['product_id'] ?? [];
$quantities = $_POST['quantity_ordered'] ?? [];
$unitCosts = $_POST['unit_cost'] ?? [];
$lineExpectedAts = $_POST['line_expected_at'] ?? [];
$lineNotes = $_POST['line_notes'] ?? [];

if (!is_array($productIds)) {
    $productIds = [$productIds];
}
if (!is_array($quantities)) {
    $quantities = [$quantities];
}
if (!is_array($unitCosts)) {
    $unitCosts = [$unitCosts];
}
if (!is_array($lineExpectedAts)) {
    $lineExpectedAts = [$lineExpectedAts];
}
if (!is_array($lineNotes)) {
    $lineNotes = [$lineNotes];
}

try {
    $lines = erp_purchases_normalize_order_lines($productIds, $quantities, $unitCosts, $lineExpectedAts, $lineNotes);
    $expectedAt = $expectedAtRaw !== '' ? $expectedAtRaw : null;

    $pdo->beginTransaction();
    $result = erp_purchases_create_order($pdo, $supplierId, $warehouseId, $lines, $status, $expectedAt, $notes !== '' ? $notes : null, $currentUserId);
    $pdo->commit();

    return ['ok' => true, 'message' => 'Pedido ' . $result['order_number'] . ' creado correctamente.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('ERP compras save_purchase_order: ' . $e->getMessage());
    return ['ok' => false, 'error' => $e instanceof RuntimeException || $e instanceof InvalidArgumentException ? $e->getMessage() : 'No se pudo crear el pedido de compra.'];
}
