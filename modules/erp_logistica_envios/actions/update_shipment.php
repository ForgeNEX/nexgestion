<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/_guard.php';
$guard = erp_logistica_envios_action_bootstrap(__FILE__, ['erp_log_env_trazabilidad.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../lib.php';
erp_shipping_ensure_schema($pdo);

$shipmentId = (int) ($_POST['shipment_id'] ?? 0);
$status = trim((string) ($_POST['status'] ?? 'prepared'));
$carrier = trim((string) ($_POST['carrier'] ?? ''));
$trackingCode = trim((string) ($_POST['tracking_code'] ?? ''));
$notes = trim((string) ($_POST['notes'] ?? ''));

try {
    $pdo->beginTransaction();
    $shipment = erp_shipping_update_shipment($pdo, $shipmentId, $status, $carrier, $trackingCode, $notes);
    $pdo->commit();

    return ['ok' => true, 'message' => 'Expedición ' . (string) ($shipment['shipment_number'] ?? '') . ' actualizada correctamente.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('ERP envios update_shipment: ' . $e->getMessage());
    return ['ok' => false, 'error' => $e instanceof RuntimeException || $e instanceof InvalidArgumentException ? $e->getMessage() : 'No se pudo actualizar la expedición.'];
}
