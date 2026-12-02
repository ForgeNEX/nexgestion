<?php
require_once __DIR__ . '/_guard.php';
$guard = inventory_sat_action_bootstrap(__FILE__, ['sat_order_form.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/inventory_sat/actions/add_order_part.php
require_once __DIR__ . '/../../../db.php';

$orderId = (int) ($_POST['order_id'] ?? 0);
$inventoryId = (int) ($_POST['inventory_id'] ?? 0);
$quantity = (int) ($_POST['quantity'] ?? 1);

if ($orderId <= 0 || $inventoryId <= 0 || $quantity <= 0) {
    return ['ok' => false, 'error' => 'Datos inválidos.'];
}

try {
    $pdo->beginTransaction();

    // 1. Obtener precio de venta y comprobar stock
    $stmtInv = $pdo->prepare("SELECT sale_price, stock_quantity FROM mod_sat_inventory WHERE id = ? FOR UPDATE");
    $stmtInv->execute([$inventoryId]);
    $item = $stmtInv->fetch(PDO::FETCH_ASSOC);

    if (!$item) {
        throw new Exception("Artículo no encontrado.");
    }
    
    if ($item['stock_quantity'] < $quantity) {
        $pdo->rollBack();
        return ['ok' => false, 'error' => 'No hay suficiente stock disponible.'];
    }

    // 2. Insertar en la orden
    $insert = $pdo->prepare("INSERT INTO mod_sat_order_parts (order_id, inventory_id, quantity, unit_price) VALUES (?, ?, ?, ?)");
    $insert->execute([$orderId, $inventoryId, $quantity, $item['sale_price']]);

    // 3. Descontar del inventario
    $updateInv = $pdo->prepare("UPDATE mod_sat_inventory SET stock_quantity = stock_quantity - ? WHERE id = ?");
    $updateInv->execute([$quantity, $inventoryId]);

    $pdo->commit();
    
    $_GET['id'] = $orderId;
    return ['ok' => true];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('Error add_order_part sat: ' . $e->getMessage());
    return ['ok' => false, 'error' => $e->getMessage() ?: 'Error al añadir la pieza.'];
}
