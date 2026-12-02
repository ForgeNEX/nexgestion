<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/_guard.php';
$guard = erp_logistica_envios_action_bootstrap(__FILE__, ['erp_log_env_garantias.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../lib.php';
erp_shipping_ensure_schema($pdo);

$orderId = (int) ($_POST['order_id'] ?? 0);
$shipmentId = (int) ($_POST['shipment_id'] ?? 0);
$status = trim((string) ($_POST['status'] ?? 'open'));
$issueType = trim((string) ($_POST['issue_type'] ?? 'general'));
$notes = trim((string) ($_POST['notes'] ?? ''));
$resolutionNotes = trim((string) ($_POST['resolution_notes'] ?? ''));

try {
    $result = erp_shipping_create_warranty_case($pdo, $orderId, $shipmentId > 0 ? $shipmentId : null, $status, $issueType, $notes, $resolutionNotes);
    return ['ok' => true, 'message' => 'Caso ' . $result['case_number'] . ' registrado correctamente.'];
} catch (Throwable $e) {
    error_log('ERP envios save_warranty: ' . $e->getMessage());
    return ['ok' => false, 'error' => $e instanceof RuntimeException || $e instanceof InvalidArgumentException ? $e->getMessage() : 'No se pudo registrar la garantía.'];
}
