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

$orderId = (int) ($_POST['order_id'] ?? 0);
$warehouseId = (int) ($_POST['warehouse_id'] ?? 0);
$status = trim((string) ($_POST['status'] ?? 'draft'));
$notes = trim((string) ($_POST['notes'] ?? ''));
$currentUserId = (int) ($GLOBALS['current_user_id'] ?? ($_SESSION['user_id'] ?? 0));

try {
    $pdo->beginTransaction();
    $order = erp_sales_update_order_management($pdo, $orderId, $status, $notes, $warehouseId > 0 ? $warehouseId : null, $currentUserId);
    $pdo->commit();

    return ['ok' => true, 'message' => 'Pedido ' . (string) ($order['order_number'] ?? '') . ' actualizado correctamente.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('ERP ventas update_order: ' . $e->getMessage());
    return ['ok' => false, 'error' => $e instanceof RuntimeException || $e instanceof InvalidArgumentException ? $e->getMessage() : 'No se pudo actualizar el pedido.'];
}
