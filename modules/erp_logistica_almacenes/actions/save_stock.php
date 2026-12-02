<?php
require_once __DIR__ . '/_guard.php';
$guard = erp_logistica_almacenes_action_bootstrap(__FILE__, ['erp_log_alm_stock.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';

erp_warehouse_ensure_schema($pdo);

$mode = trim((string) ($_POST['mode'] ?? ''));
$currentUserId = (int) ($_SESSION['user_id'] ?? 0);

try {
    if ($mode === 'warehouse') {
        $code = trim((string) ($_POST['code'] ?? ''));
        $name = trim((string) ($_POST['name'] ?? ''));
        $city = trim((string) ($_POST['city'] ?? ''));

        if ($code === '' || $name === '') {
            return ['ok' => false, 'error' => 'Código y nombre del almacén son obligatorios.'];
        }

        $stmt = $pdo->prepare('INSERT INTO erp_warehouses (code, name, city) VALUES (?, ?, ?)');
        $stmt->execute([$code, $name, $city !== '' ? $city : null]);

        return ['ok' => true, 'message' => 'Almacén creado correctamente.'];
    }

    if ($mode === 'adjustment') {
        $warehouseId = (int) ($_POST['warehouse_id'] ?? 0);
        $productId = (int) ($_POST['product_id'] ?? 0);
        $quantityDelta = $_POST['quantity_delta'] ?? '';
        $notes = trim((string) ($_POST['notes'] ?? ''));

        if ($warehouseId <= 0 || $productId <= 0 || $quantityDelta == 0.0) {
            return ['ok' => false, 'error' => 'Almacén, producto y ajuste son obligatorios.'];
        }

        $pdo->beginTransaction();
        erp_warehouse_apply_adjustment($pdo, $warehouseId, $productId, $quantityDelta, $notes, $currentUserId);
        $pdo->commit();

        return ['ok' => true, 'message' => 'Stock ajustado correctamente.'];
    }

    return ['ok' => false, 'error' => 'Modo de operación no válido.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('ERP almacenes save_stock: ' . $e->getMessage());
    if (stripos($e->getMessage(), 'unique') !== false || stripos($e->getMessage(), 'duplicate') !== false) {
        return ['ok' => false, 'error' => 'El código del almacén ya existe.'];
    }
    return ['ok' => false, 'error' => 'No se pudo guardar el cambio de stock.'];
}
