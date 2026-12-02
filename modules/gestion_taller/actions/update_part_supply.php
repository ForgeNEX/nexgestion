<?php
require_once __DIR__ . '/_guard.php';
$guard = gestion_taller_action_bootstrap(__FILE__, ['gt_pedidos.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/settings.php';
require_once __DIR__ . '/../lib/compras.php';

$currentUserId = isset($current_user_id) ? (int) $current_user_id : null;
gtalm_prepare($pdo);
gt_workshop_ensure_supplier_orders_schema($pdo);

$partId = (int) ($_POST['part_id'] ?? 0);
$orderId = (int) ($_POST['work_order_id'] ?? 0);
$erpProductId = (int) ($_POST['erp_product_id'] ?? 0);
$erpSupplierId = (int) ($_POST['erp_supplier_id'] ?? 0);
$supplierId = (int) ($_POST['supplier_id'] ?? 0);
$supplierName = trim((string) ($_POST['supplier_name'] ?? ''));
$supplierReference = trim((string) ($_POST['supplier_reference'] ?? ''));
$supplyStatus = trim((string) ($_POST['supply_status'] ?? 'stock'));
$expectedAt = trim((string) ($_POST['expected_at'] ?? ''));
$supplyNotes = trim((string) ($_POST['supply_notes'] ?? ''));

$allowedStatuses = array_keys(gt_part_supply_status_options());
if (!in_array($supplyStatus, $allowedStatuses, true)) {
    return ['ok' => false, 'error' => 'Estado de pieza inválido.'];
}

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

if ($partId <= 0 || $orderId <= 0) {
    return ['ok' => false, 'error' => 'Pieza inválida.'];
}

try {
    $stmt = $pdo->prepare('SELECT * FROM mod_gt_parts_used WHERE id = ? AND work_order_id = ? LIMIT 1');
    $stmt->execute([$partId, $orderId]);
    $part = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$part) {
        return ['ok' => false, 'error' => 'No se encontró la pieza.'];
    }
    // Coherencia con Compras: si la pieza está en un pedido de compra, su estado lo lleva el
    // pedido (envío y recepción con albarán); sin pedido, «Recibida»/«Montada» no se ponen a mano.
    $previousStatus = (string) ($part['supply_status'] ?? 'stock');
    $gtcmpPedido = gtcmp_pedidos_de_piezas($pdo, [$partId])[$partId] ?? null;
    if (!in_array($supplyStatus, gtcmp_seguimiento_permitidos($previousStatus, $gtcmpPedido), true)) {
        if ($gtcmpPedido !== null) {
            return ['ok' => false, 'error' => 'Está en el pedido ' . $gtcmpPedido['public_code'] . ': su estado se cambia en Compras (enviar, recibir con albarán o cancelar el pedido).'];
        }
        return ['ok' => false, 'error' => 'Sin pedido de compra no se marca «' . gt_part_supply_status_label($supplyStatus) . '» a mano: crea el pedido de compra y recíbelo en Compras.'];
    }
    if ($gtcmpPedido !== null) {
        // El proveedor es el del pedido: no se cambia desde aquí.
        $supplierId = (int) ($part['supplier_id'] ?? 0);
        $supplierName = trim((string) ($part['supplier_name'] ?? ''));
    }
    $erpProductSku = trim((string) ($part['erp_product_sku'] ?? ''));
    if ($erpProductId > 0) {
        $erpSnapshot = gt_fetch_erp_product_snapshot($pdo, $erpProductId);
        if (!$erpSnapshot) {
            return ['ok' => false, 'error' => 'El producto ERP seleccionado no existe.'];
        }
        $erpProductSku = trim((string) ($erpSnapshot['sku'] ?? ''));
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

    $orderedAt = !empty($part['ordered_at']) ? (string) $part['ordered_at'] : null;
    $receivedAt = !empty($part['received_at']) ? (string) $part['received_at'] : null;
    $installedAt = !empty($part['installed_at']) ? (string) $part['installed_at'] : null;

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
        if ($supplyStatus === 'to_order') {
            $receivedAt = null;
        }
        if ($supplyStatus !== 'installed') {
            $installedAt = null;
        }
    }

    $pdo->beginTransaction();
    $update = $pdo->prepare('UPDATE mod_gt_parts_used
        SET erp_product_id = ?, erp_product_sku = ?, erp_supplier_id = ?, supplier_id = ?, supplier_name = ?, supplier_reference = ?, supply_status = ?, expected_at = ?, ordered_at = ?, received_at = ?, installed_at = ?, supply_notes = ?
        WHERE id = ? AND work_order_id = ?');
    $update->execute([
        $erpProductId > 0 ? $erpProductId : null,
        $erpProductSku !== '' ? $erpProductSku : null,
        $erpSupplierId > 0 ? $erpSupplierId : null,
        $supplierId > 0 ? $supplierId : null,
        $supplierName !== '' ? $supplierName : null,
        $supplierReference !== '' ? $supplierReference : null,
        $supplyStatus,
        $expectedAt,
        $orderedAt,
        $receivedAt,
        $installedAt,
        $supplyNotes !== '' ? $supplyNotes : null,
        $partId,
        $orderId,
    ]);
    gtalm_sync_part($pdo, $partId, (int) $currentUserId);

    $eventBits = [$part['part_name'] ?? ('Pieza #' . $partId), gt_part_supply_status_label($previousStatus) . ' -> ' . gt_part_supply_status_label($supplyStatus)];
    if ($supplierName !== '') {
        $eventBits[] = 'Proveedor: ' . $supplierName;
    }
    if ($expectedAt !== null) {
        $eventBits[] = 'Prevista: ' . $expectedAt;
    }
    $eventStmt = $pdo->prepare("INSERT INTO mod_gt_work_order_events (work_order_id, event_type, title, description, is_public, created_by_user_id) VALUES (?, 'parts', 'Seguimiento de pieza actualizado', ?, 0, ?)");
    $eventStmt->execute([$orderId, implode(' · ', $eventBits), $currentUserId]);
    $pdo->commit();

    if ($previousStatus !== 'received' && $supplyStatus === 'received') {
        require_once __DIR__ . '/_notify.php';
        gt_notify_for_order($pdo, $orderId, 'part_received', [
            'part_name' => (string) ($part['part_name'] ?? ('Pieza #' . $partId)),
            'status_label' => gt_part_supply_status_label($supplyStatus),
        ]);
    }

    return ['ok' => true, 'message' => 'Seguimiento de pieza actualizado.'];
} catch (GtStockException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    return ['ok' => false, 'error' => $e->getMessage()];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('update_part_supply gestion_taller: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo actualizar el seguimiento de la pieza.'];
}
