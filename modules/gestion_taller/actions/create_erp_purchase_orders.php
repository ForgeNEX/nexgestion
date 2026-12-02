<?php
require_once __DIR__ . '/_guard.php';
$guard = gestion_taller_action_bootstrap(__FILE__, ['gtot_orden.editar', 'gt_orden.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/settings.php';

$currentUserId = isset($current_user_id) ? (int) $current_user_id : 0;
gt_workshop_ensure_operational_schema($pdo);

$orderId = (int) ($_POST['work_order_id'] ?? 0);
$warehouseId = (int) ($_POST['warehouse_id'] ?? 0);

if ($orderId <= 0 || $warehouseId <= 0) {
    return ['ok' => false, 'error' => 'Orden y almacén ERP son obligatorios.'];
}

if (!gt_erp_bridge_require_purchases($pdo) || !gt_erp_bridge_require_warehouse($pdo)) {
    return ['ok' => false, 'error' => 'El puente con Compras/Almacenes ERP no está disponible.'];
}

try {
    erp_purchases_ensure_schema($pdo);
    erp_warehouse_ensure_schema($pdo);

    $warehouseOk = false;
    foreach (gt_fetch_erp_warehouse_options($pdo) as $warehouseRow) {
        if ((int) ($warehouseRow['id'] ?? 0) === $warehouseId) {
            $warehouseOk = true;
            break;
        }
    }
    if (!$warehouseOk) {
        return ['ok' => false, 'error' => 'El almacén ERP seleccionado no existe.'];
    }

    $stmtOrder = $pdo->prepare("
        SELECT o.id, o.public_code, o.status, c.name AS client_name, v.plate
        FROM mod_gt_work_orders o
        INNER JOIN clients c ON c.id = o.client_id
        INNER JOIN mod_gt_vehicles v ON v.id = o.vehicle_id
        WHERE o.id = ?
        LIMIT 1
    ");
    $stmtOrder->execute([$orderId]);
    $order = $stmtOrder->fetch(PDO::FETCH_ASSOC);
    if (!$order) {
        return ['ok' => false, 'error' => 'La orden no existe.'];
    }

    $stmtParts = $pdo->prepare("
        SELECT *
        FROM mod_gt_parts_used
        WHERE work_order_id = ?
          AND COALESCE(supply_status, 'stock') = 'to_order'
          AND COALESCE(erp_product_id, 0) > 0
          AND COALESCE(erp_supplier_id, 0) > 0
          AND COALESCE(erp_purchase_order_line_id, 0) = 0
        ORDER BY erp_supplier_id ASC, id ASC
    ");
    $stmtParts->execute([$orderId]);
    $parts = $stmtParts->fetchAll(PDO::FETCH_ASSOC) ?: [];
    if ($parts === []) {
        return ['ok' => false, 'error' => 'No hay piezas pendientes con producto ERP y proveedor ERP listas para compra.'];
    }

    $grouped = [];
    foreach ($parts as $part) {
        $supplierId = (int) ($part['erp_supplier_id'] ?? 0);
        if ($supplierId <= 0) {
            continue;
        }
        $grouped[$supplierId][] = $part;
    }
    if ($grouped === []) {
        return ['ok' => false, 'error' => 'No hay piezas agrupables por proveedor ERP.'];
    }

    $createdOrders = [];
    $updatedParts = 0;
    $now = date('Y-m-d H:i:s');

    $pdo->beginTransaction();
    foreach ($grouped as $erpSupplierId => $supplierParts) {
        $lines = [];
        foreach ($supplierParts as $part) {
            $lines[] = [
                'product_id' => (int) ($part['erp_product_id'] ?? 0),
                'quantity_ordered' => (float) ($part['quantity'] ?? 0),
                'unit_cost' => (float) ($part['unit_cost'] ?? 0),
                'expected_at' => !empty($part['expected_at']) ? (string) $part['expected_at'] : null,
                'notes' => trim((string) (($part['part_name'] ?? 'Pieza') . ' · OT ' . (string) ($order['public_code'] ?? ''))),
            ];
        }

        $notes = 'Generado desde Taller · OT ' . (string) ($order['public_code'] ?? ('#' . $orderId)) . ' · ' . (string) ($order['plate'] ?? '') . ' · ' . (string) ($order['client_name'] ?? '');
        $created = erp_purchases_create_order(
            $pdo,
            $erpSupplierId,
            $warehouseId,
            $lines,
            'sent',
            null,
            $notes,
            $currentUserId
        );
        $purchaseOrderId = (int) ($created['order_id'] ?? 0);
        $purchaseOrderNumber = (string) ($created['order_number'] ?? '');
        if ($purchaseOrderId <= 0) {
            throw new RuntimeException('No se pudo crear el pedido ERP.');
        }

        $erpOrder = erp_purchases_fetch_order_by_id($pdo, $purchaseOrderId);
        $erpLines = array_values($erpOrder['lines'] ?? []);

        $updatePart = $pdo->prepare("
            UPDATE mod_gt_parts_used
            SET supply_status = 'ordered',
                ordered_at = COALESCE(ordered_at, ?),
                erp_purchase_order_id = ?,
                erp_purchase_order_line_id = ?
            WHERE id = ?
              AND work_order_id = ?
        ");
        foreach ($supplierParts as $index => $part) {
            $erpLineId = (int) ($erpLines[$index]['id'] ?? 0);
            $updatePart->execute([$now, $purchaseOrderId, $erpLineId > 0 ? $erpLineId : null, (int) ($part['id'] ?? 0), $orderId]);
            $updatedParts += $updatePart->rowCount();
        }

        $createdOrders[] = $purchaseOrderNumber !== '' ? $purchaseOrderNumber : ('#' . $purchaseOrderId);
    }

    $eventStmt = $pdo->prepare("
        INSERT INTO mod_gt_work_order_events (work_order_id, event_type, title, description, is_public, created_by_user_id)
        VALUES (?, 'parts', 'Pedido ERP generado', ?, 0, ?)
    ");
    $eventStmt->execute([
        $orderId,
        'Compras ERP: ' . implode(', ', $createdOrders) . ' · Piezas afectadas: ' . $updatedParts,
        $currentUserId > 0 ? $currentUserId : null,
    ]);

    $pdo->commit();
    return ['ok' => true, 'message' => 'Pedidos ERP generados: ' . implode(', ', $createdOrders) . '.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('create_erp_purchase_orders gestion_taller: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudieron generar los pedidos ERP desde la orden.'];
}
