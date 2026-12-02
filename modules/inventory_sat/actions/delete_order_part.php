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

// modules/inventory_sat/actions/delete_order_part.php
require_once __DIR__ . '/../../../db.php';

$partId = (int) ($_POST['part_id'] ?? 0);
$orderId = (int) ($_POST['order_id'] ?? 0);

if ($partId <= 0) {
    return ['ok' => false, 'error' => 'Pieza no válida.'];
}

try {
    $pdo->beginTransaction();

    // 1. Obtener info de la pieza asignada
    $stmtPart = $pdo->prepare("SELECT inventory_id, quantity FROM mod_sat_order_parts WHERE id = ? FOR UPDATE");
    $stmtPart->execute([$partId]);
    $part = $stmtPart->fetch(PDO::FETCH_ASSOC);

    if ($part) {
        // 2. Eliminar de la orden
        $delete = $pdo->prepare("DELETE FROM mod_sat_order_parts WHERE id = ?");
        $delete->execute([$partId]);

        // 3. Restaurar stock
        $updateInv = $pdo->prepare("UPDATE mod_sat_inventory SET stock_quantity = stock_quantity + ? WHERE id = ?");
        $updateInv->execute([$part['quantity'], $part['inventory_id']]);
    }

    $pdo->commit();
    
    $_GET['id'] = $orderId;
    return ['ok' => true];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('Error delete_order_part sat: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'Error al eliminar la pieza de la orden.'];
}
