<?php
require_once __DIR__ . '/_guard.php';
$guard = gestion_taller_action_bootstrap(__FILE__, ['gtot_orden.editar', 'gt_orden.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/settings.php';
require_once __DIR__ . '/../lib/almacen.php';
require_once __DIR__ . '/../lib/cierre.php';
$currentUserId = isset($current_user_id) ? (int) $current_user_id : null;

$orderId = (int) ($_POST['work_order_id'] ?? 0);
$partId = (int) ($_POST['part_id'] ?? 0);
$partName = trim((string) ($_POST['part_name'] ?? ''));
$erpProductId = (int) ($_POST['erp_product_id'] ?? 0);
$catPiezaId = (int) ($_POST['cat_pieza_id'] ?? 0);
$erpSupplierId = (int) ($_POST['erp_supplier_id'] ?? 0);
$qty = (float) ($_POST['quantity'] ?? 0);
$unitCost = (float) ($_POST['unit_cost'] ?? 0);
$unitPrice = (float) ($_POST['unit_price'] ?? 0);
$descuentoPct = min(100.0, max(0.0, (float) str_replace(',', '.', (string) ($_POST['descuento_pct'] ?? 0))));
$supplierId = (int) ($_POST['supplier_id'] ?? 0);
$supplierName = trim((string) ($_POST['supplier_name'] ?? ''));
$supplierReference = trim((string) ($_POST['supplier_reference'] ?? ''));
$supplyStatus = trim((string) ($_POST['supply_status'] ?? 'stock'));
$expectedAt = trim((string) ($_POST['expected_at'] ?? ''));
$supplyNotes = trim((string) ($_POST['supply_notes'] ?? ''));
$isPublic = isset($_POST['is_public']) ? 1 : 0;

$allowedSupplyStatuses = array_keys(gt_part_supply_status_options());
if (!in_array($supplyStatus, $allowedSupplyStatuses, true)) {
    $supplyStatus = 'stock';
}
gtalm_prepare($pdo);
gtcie_ensure_schema($pdo);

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

if ($orderId <= 0 || $partId <= 0 || ($partName === '' && $erpProductId <= 0 && $catPiezaId <= 0) || $qty <= 0) {
    return ['ok' => false, 'error' => 'Pieza, cantidad y orden son obligatorios.'];
}

try {
    $prevStmt = $pdo->prepare('SELECT supply_status, ordered_at, received_at, installed_at FROM mod_gt_parts_used WHERE id = ? AND work_order_id = ? LIMIT 1');
    $prevStmt->execute([$partId, $orderId]);
    $previous = $prevStmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $previousStatus = (string) ($previous['supply_status'] ?? 'stock');
    // Con pedido de compra el estado lo lleva Compras: mismas reglas que «Pedidos de piezas».
    if (is_file(__DIR__ . '/../lib/compras.php')) {
        require_once __DIR__ . '/../lib/compras.php';
        if (function_exists('gtcmp_seguimiento_permitidos')) {
            $gtPedidoPieza = gtcmp_pedidos_de_piezas($pdo, [$partId])[$partId] ?? null;
            if (!in_array($supplyStatus, gtcmp_seguimiento_permitidos($previousStatus, $gtPedidoPieza), true)) {
                $supplyStatus = $previousStatus;
            }
        }
    }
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
    $catPieza = null;
    if ($catPiezaId > 0) {
        // Pieza del catálogo del taller: rellena lo que no se haya tecleado.
        $catPieza = gtcat_pieza($pdo, $catPiezaId);
        if ($catPieza === null) {
            return ['ok' => false, 'error' => 'La pieza del catálogo ya no existe.'];
        }
        if ($partName === '') {
            $partName = (string) $catPieza['nombre'];
        }
        if ($unitCost <= 0) {
            $unitCost = gtcat_coste_referencia($pdo, $catPieza, $supplierId);
        }
        if ($unitPrice <= 0) {
            $unitPrice = (float) $catPieza['pvp'];
        }
        if ($supplierReference === '') {
            $supplierReference = (string) ($catPieza['ref_proveedor'] ?? '');
        }
        if ($supplierId <= 0 && (int) ($catPieza['proveedor_id'] ?? 0) > 0) {
            $supplierId = (int) $catPieza['proveedor_id'];
        }
    }
    $erpProductSku = null;
    if ($erpProductId > 0) {
        $erpSnapshot = gt_fetch_erp_product_snapshot($pdo, $erpProductId);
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
        foreach (gt_fetch_erp_suppliers_basic($pdo, false, 500) as $erpSupplierRow) {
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
        gt_workshop_ensure_providers_schema($pdo);
        $supplierStmt = $pdo->prepare('SELECT name FROM mod_gt_suppliers WHERE id = ? LIMIT 1');
        $supplierStmt->execute([$supplierId]);
        $supplierRowName = trim((string) ($supplierStmt->fetchColumn() ?: ''));
        if ($supplierRowName !== '') {
            $supplierName = $supplierRowName;
        } else {
            $supplierId = 0;
        }
    }
    $pdo->beginTransaction();
    $stmt = $pdo->prepare('UPDATE mod_gt_parts_used SET part_name = ?, descuento_pct = ?, cat_pieza_id = ?, erp_product_id = ?, erp_product_sku = ?, erp_supplier_id = ?, quantity = ?, unit_cost = ?, unit_price = ?, supplier_id = ?, supplier_name = ?, supplier_reference = ?, supply_status = ?, expected_at = ?, ordered_at = ?, received_at = ?, installed_at = ?, supply_notes = ?, is_public = ? WHERE id = ? AND work_order_id = ?');
    $stmt->execute([$partName, $descuentoPct, $catPieza !== null ? $catPiezaId : null, $erpProductId > 0 ? $erpProductId : null, $erpProductSku !== '' ? $erpProductSku : null, $erpSupplierId > 0 ? $erpSupplierId : null, $qty, $unitCost, $unitPrice, $supplierId > 0 ? $supplierId : null, $supplierName !== '' ? $supplierName : null, $supplierReference !== '' ? $supplierReference : null, $supplyStatus, $expectedAt, $orderedAt, $receivedAt, $installedAt, $supplyNotes !== '' ? $supplyNotes : null, $isPublic, $partId, $orderId]);
    if ($stmt->rowCount() < 1) {
        $existsStmt = $pdo->prepare('SELECT id FROM mod_gt_parts_used WHERE id = ? AND work_order_id = ? LIMIT 1');
        $existsStmt->execute([$partId, $orderId]);
        if (!$existsStmt->fetchColumn()) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'No se encontró la pieza a actualizar.'];
        }
    }
    gtalm_sync_part($pdo, $partId, (int) $currentUserId);
    if ($previousStatus !== $supplyStatus) {
        try {
            $summary = $partName . ' · ' . gt_part_supply_status_label($previousStatus) . ' -> ' . gt_part_supply_status_label($supplyStatus);
            if ($supplierName !== '') {
                $summary .= ' · Proveedor: ' . $supplierName;
            }
            if ($expectedAt !== null) {
                $summary .= ' · Prevista: ' . $expectedAt;
            }
            $eventStmt = $pdo->prepare("INSERT INTO mod_gt_work_order_events (work_order_id, event_type, title, description, is_public, created_by_user_id) VALUES (?, 'parts', 'Estado de pieza actualizado', ?, 0, ?)");
            $eventStmt->execute([$orderId, $summary, $currentUserId]);
        } catch (Throwable $e) {
        }
    }
    $pdo->commit();
    return ['ok' => true, 'message' => 'Pieza actualizada.'];
} catch (GtStockException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    return ['ok' => false, 'error' => $e->getMessage()];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('update_part gestion_taller: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo actualizar la pieza.'];
}
