<?php
require_once __DIR__ . '/_guard.php';
$guard = taller_reparaciones_action_bootstrap(__FILE__, ['tr_orden.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/settings.php';
$currentUserId = isset($current_user_id) ? (int) $current_user_id : null;

$orderId = (int) ($_POST['work_order_id'] ?? 0);
$partId = (int) ($_POST['part_id'] ?? 0);
$partName = trim((string) ($_POST['part_name'] ?? ''));
$erpProductId = (int) ($_POST['erp_product_id'] ?? 0);
$erpSupplierId = (int) ($_POST['erp_supplier_id'] ?? 0);
$qty = (float) ($_POST['quantity'] ?? 0);
$unitCost = (float) ($_POST['unit_cost'] ?? 0);
$unitPrice = (float) ($_POST['unit_price'] ?? 0);
$supplierId = (int) ($_POST['supplier_id'] ?? 0);
$supplierName = trim((string) ($_POST['supplier_name'] ?? ''));
$supplierReference = trim((string) ($_POST['supplier_reference'] ?? ''));
$supplyStatus = trim((string) ($_POST['supply_status'] ?? 'stock'));
$expectedAt = trim((string) ($_POST['expected_at'] ?? ''));
$supplyNotes = trim((string) ($_POST['supply_notes'] ?? ''));
$isPublic = isset($_POST['is_public']) ? 1 : 0;

$allowedSupplyStatuses = array_keys(tr_part_supply_status_options());
if (!in_array($supplyStatus, $allowedSupplyStatuses, true)) {
    $supplyStatus = 'stock';
}
tr_workshop_ensure_operational_schema($pdo);

$normalizeDate = static function (string $value): ?string {
    $value = trim($value);
    if ($value === '') {
        return null;
    }
    $value = str_replace('T', ' ', $value);
    if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $value)) {
        $value .= ':00';
    }
    return $value;
};
$expectedAt = $normalizeDate($expectedAt);

if ($orderId <= 0 || $partId <= 0 || ($partName === '' && $erpProductId <= 0) || $qty <= 0) {
    return ['ok' => false, 'error' => 'Pieza, cantidad y orden son obligatorios.'];
}

try {
    $prevStmt = $pdo->prepare('SELECT supply_status, ordered_at, received_at, installed_at FROM mod_tr_parts_used WHERE id = ? AND work_order_id = ? LIMIT 1');
    $prevStmt->execute([$partId, $orderId]);
    $previous = $prevStmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $previousStatus = (string) ($previous['supply_status'] ?? 'stock');
    $orderedAt = !empty($previous['ordered_at']) ? (string) $previous['ordered_at'] : null;
    $receivedAt = !empty($previous['received_at']) ? (string) $previous['received_at'] : null;
    $installedAt = !empty($previous['installed_at']) ? (string) $previous['installed_at'] : null;
    if (in_array($supplyStatus, ['ordered', 'received', 'installed'], true) && $orderedAt === null) {
        $orderedAt = date('Y-m-d H:i:s');
    }
    if (in_array($supplyStatus, ['received', 'installed'], true) && $receivedAt === null) {
        $receivedAt = date('Y-m-d H:i:s');
    }
    if ($supplyStatus === 'installed' && $installedAt === null) {
        $installedAt = date('Y-m-d H:i:s');
    }
    if (in_array($supplyStatus, ['stock', 'to_order', 'cancelled'], true)) {
        $receivedAt = $supplyStatus === 'stock' ? ($receivedAt ?? date('Y-m-d H:i:s')) : null;
        $installedAt = null;
    }
    $erpProductSku = null;
    if ($erpProductId > 0) {
        $erpSnapshot = tr_fetch_erp_product_snapshot($pdo, $erpProductId);
        if (!$erpSnapshot) {
            return ['ok' => false, 'error' => 'El producto ERP seleccionado no existe.'];
        }
        $erpProductSku = trim((string) ($erpSnapshot['sku'] ?? ''));
        if ($partName === '') {
            $partName = trim((string) ($erpSnapshot['name'] ?? ''));
        }
        if ($unitCost <= 0) {
            $unitCost = (float) ($erpSnapshot['price_cost'] ?? 0);
        }
        if ($unitPrice <= 0) {
            $unitPrice = (float) ($erpSnapshot['price_sale'] ?? 0);
        }
    }
    if ($erpSupplierId > 0) {
        $erpSupplierSnapshot = null;
        foreach (tr_fetch_erp_suppliers_basic($pdo, false, 500) as $erpSupplierRow) {
            if ((int) ($erpSupplierRow['id'] ?? 0) === $erpSupplierId) {
                $erpSupplierSnapshot = $erpSupplierRow;
                break;
            }
        }
        if (!$erpSupplierSnapshot) {
            return ['ok' => false, 'error' => 'El proveedor ERP seleccionado no existe.'];
        }
    }

    if ($supplierId > 0) {
        tr_workshop_ensure_providers_schema($pdo);
        $supplierStmt = $pdo->prepare('SELECT name FROM mod_tr_suppliers WHERE id = ? LIMIT 1');
        $supplierStmt->execute([$supplierId]);
        $supplierRowName = trim((string) ($supplierStmt->fetchColumn() ?: ''));
        if ($supplierRowName !== '') {
            $supplierName = $supplierRowName;
        } else {
            $supplierId = 0;
        }
    }
    $stmt = $pdo->prepare('UPDATE mod_tr_parts_used SET part_name = ?, erp_product_id = ?, erp_product_sku = ?, erp_supplier_id = ?, quantity = ?, unit_cost = ?, unit_price = ?, supplier_id = ?, supplier_name = ?, supplier_reference = ?, supply_status = ?, expected_at = ?, ordered_at = ?, received_at = ?, installed_at = ?, supply_notes = ?, is_public = ? WHERE id = ? AND work_order_id = ?');
    $stmt->execute([$partName, $erpProductId > 0 ? $erpProductId : null, $erpProductSku !== '' ? $erpProductSku : null, $erpSupplierId > 0 ? $erpSupplierId : null, $qty, $unitCost, $unitPrice, $supplierId > 0 ? $supplierId : null, $supplierName !== '' ? $supplierName : null, $supplierReference !== '' ? $supplierReference : null, $supplyStatus, $expectedAt, $orderedAt, $receivedAt, $installedAt, $supplyNotes !== '' ? $supplyNotes : null, $isPublic, $partId, $orderId]);
    if ($stmt->rowCount() < 1) {
        $existsStmt = $pdo->prepare('SELECT id FROM mod_tr_parts_used WHERE id = ? AND work_order_id = ? LIMIT 1');
        $existsStmt->execute([$partId, $orderId]);
        if (!$existsStmt->fetchColumn()) {
            return ['ok' => false, 'error' => 'No se encontró la pieza a actualizar.'];
        }
    }
    if ($previousStatus !== $supplyStatus) {
        try {
            $summary = $partName . ' · ' . tr_part_supply_status_label($previousStatus) . ' -> ' . tr_part_supply_status_label($supplyStatus);
            if ($supplierName !== '') {
                $summary .= ' · Proveedor: ' . $supplierName;
            }
            if ($expectedAt !== null) {
                $summary .= ' · Prevista: ' . $expectedAt;
            }
            $eventStmt = $pdo->prepare("INSERT INTO mod_tr_work_order_events (work_order_id, event_type, title, description, is_public, created_by_user_id) VALUES (?, 'parts', 'Estado de pieza actualizado', ?, 0, ?)");
            $eventStmt->execute([$orderId, $summary, $currentUserId]);
        } catch (Throwable $e) {
        }
    }
    return ['ok' => true, 'message' => 'Pieza actualizada.'];
} catch (Throwable $e) {
    error_log('update_part taller_reparaciones: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo actualizar la pieza.'];
}
