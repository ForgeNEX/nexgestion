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

// modules/inventory_sat/actions/save_item.php
require_once __DIR__ . '/../../../db.php';

$id = (int) ($_POST['id'] ?? 0);
$sku = trim((string) ($_POST['sku'] ?? ''));
$name = trim((string) ($_POST['name'] ?? ''));
$description = trim((string) ($_POST['description'] ?? ''));
$stockQuantity = (int) ($_POST['stock_quantity'] ?? 0);
$minStockAlert = (int) ($_POST['min_stock_alert'] ?? 5);
$costPrice = (float) ($_POST['cost_price'] ?? 0.00);
$salePrice = (float) ($_POST['sale_price'] ?? 0.00);

if ($name === '') {
    return ['ok' => false, 'error' => 'El nombre del artículo es obligatorio.'];
}

try {
    if ($sku !== '') {
        $stmtCheck = $pdo->prepare("SELECT id FROM mod_sat_inventory WHERE sku = ? AND id != ?");
        $stmtCheck->execute([$sku, $id]);
        if ($stmtCheck->fetchColumn()) {
            return ['ok' => false, 'error' => 'Ya existe un artículo con este SKU/Referencia.'];
        }
    }

    if ($id > 0) {
        $update = $pdo->prepare('UPDATE mod_sat_inventory SET sku=?, name=?, description=?, stock_quantity=?, min_stock_alert=?, cost_price=?, sale_price=? WHERE id=?');
        $update->execute([$sku !== '' ? $sku : null, $name, $description, $stockQuantity, $minStockAlert, $costPrice, $salePrice, $id]);
    } else {
        $insert = $pdo->prepare('INSERT INTO mod_sat_inventory (sku, name, description, stock_quantity, min_stock_alert, cost_price, sale_price) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $insert->execute([$sku !== '' ? $sku : null, $name, $description, $stockQuantity, $minStockAlert, $costPrice, $salePrice]);
    }

    return ['ok' => true];
} catch (Throwable $e) {
    error_log('Error save_item sat: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'Error al guardar el artículo en el inventario.'];
}
