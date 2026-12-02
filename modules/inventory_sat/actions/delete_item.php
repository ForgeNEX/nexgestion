<?php
require_once __DIR__ . '/_guard.php';
$guard = inventory_sat_action_bootstrap(__FILE__, ['sat_inventory.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/inventory_sat/actions/delete_item.php
require_once __DIR__ . '/../../../db.php';

$id = (int) ($_POST['id'] ?? 0);

if ($id <= 0) {
    return ['ok' => false, 'error' => 'Artículo no válido.'];
}

try {
    $delete = $pdo->prepare('DELETE FROM mod_sat_inventory WHERE id = ?');
    $delete->execute([$id]);
    return ['ok' => true];
} catch (PDOException $e) {
    if ($e->getCode() == 23000) { // Foreign key constraint
        return ['ok' => false, 'error' => 'No se puede eliminar porque este artículo ya ha sido utilizado en órdenes de reparación.'];
    }
    error_log('Error delete_item sat: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'Error al eliminar el artículo.'];
}
