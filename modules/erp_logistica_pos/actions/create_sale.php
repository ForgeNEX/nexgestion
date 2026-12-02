<?php
require_once __DIR__ . '/_guard.php';
$guard = erp_logistica_pos_action_bootstrap(__FILE__, ['erp_log_pos_tpv.gestionar', 'erp_log_pos_kiosko.gestionar'], ['POST']);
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

erp_pos_ensure_schema($pdo);

$clientId = (int) ($_POST['client_id'] ?? 0);
$productIds = $_POST['product_id'] ?? [];
$quantities = $_POST['quantity'] ?? [];
$warehouseId = (int) ($_POST['warehouse_id'] ?? 0);
$notes = trim((string) ($_POST['notes'] ?? ''));
$channel = trim((string) ($_POST['channel'] ?? 'TPV'));
$paymentMethod = trim((string) ($_POST['payment_method'] ?? 'cash'));
$currentUserId = (int) ($_SESSION['user_id'] ?? 0);

if (!is_array($productIds)) {
    $productIds = [$productIds];
}
if (!is_array($quantities)) {
    $quantities = [$quantities];
}

try {
    $pdo->beginTransaction();
    $lines = erp_sales_normalize_order_lines($productIds, $quantities);
    $result = erp_pos_create_sale($pdo, $clientId, $lines, $warehouseId, $channel, $notes, $currentUserId, $paymentMethod);
    $pdo->commit();
    return ['ok' => true, 'message' => 'Venta ' . $result['order_number'] . ' registrada en caja ' . $result['cash_session_code'] . '.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('ERP pos create_sale: ' . $e->getMessage());
    return ['ok' => false, 'error' => $e instanceof RuntimeException || $e instanceof InvalidArgumentException ? $e->getMessage() : 'No se pudo registrar la venta.'];
}
