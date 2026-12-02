<?php
require_once __DIR__ . '/_guard.php';
$guard = inventory_sat_action_bootstrap(__FILE__, ['sat_panel.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/inventory_sat/actions/delete_order.php
require_once __DIR__ . '/../../../db.php';

$id = (int) ($_POST['id'] ?? 0);

if ($id <= 0) {
    return ['ok' => false, 'error' => 'Orden no válida.'];
}

try {
    // Si la orden se elimina, restaurar el stock de las piezas que tenía asignadas
    $stmtParts = $pdo->prepare("SELECT inventory_id, quantity FROM mod_sat_order_parts WHERE order_id = ?");
    $stmtParts->execute([$id]);
    $parts = $stmtParts->fetchAll(PDO::FETCH_ASSOC);

    $pdo->beginTransaction();

    foreach ($parts as $part) {
        $stmtRestore = $pdo->prepare("UPDATE mod_sat_inventory SET stock_quantity = stock_quantity + ? WHERE id = ?");
        $stmtRestore->execute([$part['quantity'], $part['inventory_id']]);
    }

    $delete = $pdo->prepare('DELETE FROM mod_sat_orders WHERE id = ?');
    $delete->execute([$id]);

    $pdo->commit();
    
    // Si se elimina desde la ficha de orden, redirigir al panel. Si se elimina desde el panel, el HTMX recarga.
    if (isset($_POST['redirect_to_panel'])) {
        header("HX-Redirect: router.php?view=sat_panel");
        exit;
    }

    return ['ok' => true];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('Error delete_order sat: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'Error al eliminar la orden.'];
}
