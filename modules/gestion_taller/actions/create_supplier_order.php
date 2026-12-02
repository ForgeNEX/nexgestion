<?php
require_once __DIR__ . '/_guard.php';
$guard = gestion_taller_action_bootstrap(__FILE__, ['gt_pedido_proveedor.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/settings.php';

$currentUserId = isset($current_user_id) ? (int) $current_user_id : null;
gt_workshop_ensure_operational_schema($pdo);
gt_workshop_ensure_providers_schema($pdo);
gt_workshop_ensure_supplier_orders_schema($pdo);
require_once __DIR__ . '/../lib/compras.php';
gtinv_ensure_schema($pdo);

$supplierId = (int) ($_POST['supplier_id'] ?? 0);
$supplierName = trim((string) ($_POST['supplier_name'] ?? ''));
$notes = trim((string) ($_POST['notes'] ?? ''));

try {
    if ($supplierId > 0) {
        $supplierStmt = $pdo->prepare('SELECT name FROM mod_gt_suppliers WHERE id = ? LIMIT 1');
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

    // Solo piezas «Pendiente de pedir» que no estén ya en otro pedido de compra vivo
    // (antes también entraban las «Pedida» y se volvían a pedir).
    $where = ["COALESCE(pu.supply_status, 'stock') = 'to_order'", gtcmp_sql_sin_pedido_activo('pu')];
    $params = [];
    if ($supplierId > 0) {
        // Sin COALESCE: en SQLite el resultado de COALESCE no tiene afinidad y el
        // parámetro (texto «1») no se igualaba al entero; en MySQL daba igual.
        $where[] = 'pu.supplier_id = ?';
        $params[] = $supplierId;
    } else {
        $where[] = "COALESCE(NULLIF(TRIM(pu.supplier_name), ''), 'Proveedor libre') = ?";
        $params[] = $supplierName;
    }

    $itemsStmt = $pdo->prepare("
        SELECT pu.*, o.public_code
        FROM mod_gt_parts_used pu
        INNER JOIN mod_gt_work_orders o ON o.id = pu.work_order_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY pu.id ASC
    ");
    $itemsStmt->execute($params);
    $items = $itemsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    if (empty($items)) {
        return ['ok' => false, 'error' => 'No hay piezas pendientes de pedir para este proveedor (las ya pedidas o en un borrador no se vuelven a pedir).'];
    }

    $code = gtcmp_codigo();
    $totalCost = 0.0;
    foreach ($items as $item) {
        $totalCost += ((float) ($item['quantity'] ?? 0)) * ((float) ($item['unit_cost'] ?? 0));
    }

    $pdo->beginTransaction();

    // Se crea en BORRADOR: en Compras se revisa, se envía (o se manda por email) y se recibe.
    // Las piezas siguen «Pendiente de pedir» hasta que el pedido se envía (cmp_enviar las pasa a «Pedida»).
    $insertOrder = $pdo->prepare("INSERT INTO mod_gt_supplier_orders (supplier_id, supplier_name, public_code, status, notes, total_cost, created_by_user_id, sent_at, origen, updated_at) VALUES (?, ?, ?, 'draft', ?, ?, ?, NULL, 'ot', CURRENT_TIMESTAMP)");
    $insertOrder->execute([
        $supplierId > 0 ? $supplierId : null,
        $supplierName,
        $code,
        $notes !== '' ? $notes : null,
        $totalCost,
        $currentUserId,
    ]);
    $supplierOrderId = (int) $pdo->lastInsertId();

    $insertItem = $pdo->prepare('INSERT INTO mod_gt_supplier_order_items (supplier_order_id, work_order_id, part_id, part_name, quantity, unit_cost, supplier_reference, expected_at, supply_status, line_total, cat_pieza_id, cantidad_recibida) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0)');
    $updatePart = $pdo->prepare('UPDATE mod_gt_parts_used SET supplier_id = ?, supplier_name = ? WHERE id = ?');
    $eventStmt = $pdo->prepare("INSERT INTO mod_gt_work_order_events (work_order_id, event_type, title, description, is_public, created_by_user_id) VALUES (?, 'parts', 'Pieza en pedido de compra (borrador)', ?, 0, ?)");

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
            'to_order',
            $lineTotal,
            ((int) ($item['cat_pieza_id'] ?? 0)) > 0 ? (int) $item['cat_pieza_id'] : null,
        ]);
        $updatePart->execute([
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

    // Lleva a la ficha del pedido en Compras (allí se envía, se manda por email y se recibe).
    gtinv_ir_a('gtcmp_pedido', ['id' => $supplierOrderId]);
    return ['ok' => true, 'message' => 'Pedido de compra ' . $code . ' creado en borrador con ' . count($items) . ' pieza(s). Revísalo y envíalo desde Compras.', 'id' => $supplierOrderId, 'public_code' => $code];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('create_supplier_order gestion_taller: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo crear el pedido de compra.'];
}
