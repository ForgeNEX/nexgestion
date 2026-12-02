<?php
require_once __DIR__ . '/_guard.php';
$guard = erp_logistica_ventas_action_bootstrap(__FILE__, ['erp_log_ventas_pedidos.gestionar'], ['POST']);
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

erp_sales_ensure_schema($pdo);

$clientId = (int) ($_POST['client_id'] ?? 0);
$productIds = $_POST['product_id'] ?? [];
$quantities = $_POST['quantity'] ?? [];
$warehouseId = (int) ($_POST['warehouse_id'] ?? 0);
$status = trim((string) ($_POST['status'] ?? 'draft'));
$notes = trim((string) ($_POST['notes'] ?? ''));
$currentUserId = (int) ($_SESSION['user_id'] ?? 0);

if (!is_array($productIds)) {
    $productIds = [$productIds];
}
if (!is_array($quantities)) {
    $quantities = [$quantities];
}

if ($clientId <= 0) {
    return ['ok' => false, 'error' => 'El cliente es obligatorio.'];
}

if (!array_key_exists($status, erp_sales_status_options())) {
    $status = 'draft';
}

try {
    $pdo->beginTransaction();
    $lines = erp_sales_normalize_order_lines($productIds, $quantities);
    $result = erp_sales_create_order($pdo, $clientId, $lines, $status, $notes, $warehouseId > 0 ? $warehouseId : null, $currentUserId);
    $pdo->commit();

    return ['ok' => true, 'message' => 'Pedido ' . $result['order_number'] . ' creado correctamente.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('ERP ventas save_order: ' . $e->getMessage());
    return ['ok' => false, 'error' => $e instanceof RuntimeException || $e instanceof InvalidArgumentException ? $e->getMessage() : 'No se pudo guardar el pedido.'];
}
