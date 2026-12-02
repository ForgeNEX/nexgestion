<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/_guard.php';
$guard = erp_logistica_envios_action_bootstrap(__FILE__, ['erp_log_env_procesar.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../lib.php';

erp_shipping_ensure_schema($pdo);

$orderId = (int) ($_POST['order_id'] ?? 0);
$warehouseId = (int) ($_POST['warehouse_id'] ?? 0);
$orderLineIds = $_POST['order_line_id'] ?? [];
$shipQuantities = $_POST['ship_quantity'] ?? [];
$sourceLocationIds = $_POST['source_location_id'] ?? [];
$carrier = trim((string) ($_POST['carrier'] ?? ''));
$trackingCode = trim((string) ($_POST['tracking_code'] ?? ''));
$status = trim((string) ($_POST['status'] ?? 'prepared'));
$notes = trim((string) ($_POST['notes'] ?? ''));
$currentUserId = (int) ($_SESSION['user_id'] ?? 0);

$lineRequests = erp_shipping_normalize_line_requests(
    is_array($orderLineIds) ? $orderLineIds : [],
    is_array($shipQuantities) ? $shipQuantities : [],
    is_array($sourceLocationIds) ? $sourceLocationIds : []
);

try {
    $pdo->beginTransaction();
    $result = erp_shipping_create_shipment($pdo, $orderId, $warehouseId, $lineRequests, $carrier, $trackingCode, $status, $notes, $currentUserId);
    $pdo->commit();
    return ['ok' => true, 'message' => 'Expedición ' . $result['shipment_number'] . ' creada correctamente.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('ERP envios save_shipment: ' . $e->getMessage());
    return ['ok' => false, 'error' => $e instanceof RuntimeException || $e instanceof InvalidArgumentException ? $e->getMessage() : 'No se pudo crear la expedición.'];
}
