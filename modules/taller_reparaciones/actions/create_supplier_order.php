<?php
require_once __DIR__ . '/_guard.php';
$guard = taller_reparaciones_action_bootstrap(__FILE__, ['tr_pedido_proveedor.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/settings.php';

$currentUserId = isset($current_user_id) ? (int) $current_user_id : null;
tr_workshop_ensure_operational_schema($pdo);
tr_workshop_ensure_providers_schema($pdo);
tr_workshop_ensure_supplier_orders_schema($pdo);

$supplierId = (int) ($_POST['supplier_id'] ?? 0);
$supplierName = trim((string) ($_POST['supplier_name'] ?? ''));
$notes = trim((string) ($_POST['notes'] ?? ''));

try {
    if ($supplierId > 0) {
        $supplierStmt = $pdo->prepare('SELECT name FROM mod_tr_suppliers WHERE id = ? LIMIT 1');
        $supplierStmt->execute([$supplierId]);
        $resolvedName = trim((string) ($supplierStmt->fetchColumn() ?: ''));
        if ($resolvedName !== '') {
            $supplierName = $resolvedName;
        } else {
            $supplierId = 0;
        }
    }
    if ($supplierName === '') {
        $supplierName = 'Proveedor libre';
    }

    $where = ["COALESCE(pu.supply_status, 'stock') IN ('to_order','ordered')"];
    $params = [];
    if ($supplierId > 0) {
        $where[] = 'COALESCE(pu.supplier_id, 0) = ?';
        $params[] = $supplierId;
    } else {
        $where[] = "COALESCE(NULLIF(TRIM(pu.supplier_name), ''), 'Proveedor libre') = ?";
        $params[] = $supplierName;
    }

    $itemsStmt = $pdo->prepare("
        SELECT pu.*, o.public_code
        FROM mod_tr_parts_used pu
        INNER JOIN mod_tr_work_orders o ON o.id = pu.work_order_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY pu.id ASC
    ");
    $itemsStmt->execute($params);
    $items = $itemsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    if (empty($items)) {
        return ['ok' => false, 'error' => 'No hay líneas pendientes para generar el pedido.'];
    }

    $code = strtoupper('PROV-' . date('ymd') . '-' . substr(bin2hex(random_bytes(3)), 0, 6));
    $totalCost = 0.0;
    foreach ($items as $item) {
        $totalCost += ((float) ($item['quantity'] ?? 0)) * ((float) ($item['unit_cost'] ?? 0));
    }

    $pdo->beginTransaction();

    $insertOrder = $pdo->prepare('INSERT INTO mod_tr_supplier_orders (supplier_id, supplier_name, public_code, status, notes, total_cost, created_by_user_id, sent_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    $insertOrder->execute([
        $supplierId > 0 ? $supplierId : null,
        $supplierName,
        $code,
        'sent',
        $notes !== '' ? $notes : null,
        $totalCost,
        $currentUserId,
        date('Y-m-d H:i:s'),
    ]);
    $supplierOrderId = (int) $pdo->lastInsertId();

    $insertItem = $pdo->prepare('INSERT INTO mod_tr_supplier_order_items (supplier_order_id, work_order_id, part_id, part_name, quantity, unit_cost, supplier_reference, expected_at, supply_status, line_total) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $updatePart = $pdo->prepare("UPDATE mod_tr_parts_used SET supply_status = 'ordered', ordered_at = COALESCE(ordered_at, ?), supplier_id = ?, supplier_name = ? WHERE id = ?");
    $eventStmt = $pdo->prepare("INSERT INTO mod_tr_work_order_events (work_order_id, event_type, title, description, is_public, created_by_user_id) VALUES (?, 'parts', 'Pedido de proveedor generado', ?, 0, ?)");
    $now = date('Y-m-d H:i:s');

    foreach ($items as $item) {
        $lineTotal = ((float) ($item['quantity'] ?? 0)) * ((float) ($item['unit_cost'] ?? 0));
        $insertItem->execute([
            $supplierOrderId,
            (int) ($item['work_order_id'] ?? 0),
            (int) ($item['id'] ?? 0),
            (string) ($item['part_name'] ?? ''),
            (float) ($item['quantity'] ?? 0),
            (float) ($item['unit_cost'] ?? 0),
            ((string) ($item['supplier_reference'] ?? '')) !== '' ? (string) $item['supplier_reference'] : null,
            ((string) ($item['expected_at'] ?? '')) !== '' ? (string) $item['expected_at'] : null,
            'ordered',
            $lineTotal,
        ]);
        $updatePart->execute([
            $now,
            $supplierId > 0 ? $supplierId : null,
            $supplierName,
            (int) ($item['id'] ?? 0),
        ]);
        $eventStmt->execute([
            (int) ($item['work_order_id'] ?? 0),
            $code . ' · ' . $supplierName . ' · ' . (string) ($item['part_name'] ?? ''),
            $currentUserId,
        ]);
    }

    $pdo->commit();

    return ['ok' => true, 'message' => 'Pedido proveedor generado: ' . $code];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('create_supplier_order taller_reparaciones: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo generar el pedido de proveedor.'];
}
