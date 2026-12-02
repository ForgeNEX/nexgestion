<?php
require_once __DIR__ . '/_guard.php';
$guard = erp_logistica_ventas_action_bootstrap(__FILE__, ['erp_log_ventas_devoluciones.gestionar'], ['POST']);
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

$returnId = (int) ($_POST['return_id'] ?? 0);
$warehouseId = (int) ($_POST['warehouse_id'] ?? 0);
$status = trim((string) ($_POST['status'] ?? 'requested'));
$reasonCode = trim((string) ($_POST['reason_code'] ?? 'general'));
$notes = trim((string) ($_POST['notes'] ?? ''));
$currentUserId = (int) ($_SESSION['user_id'] ?? 0);

try {
    $pdo->beginTransaction();
    $return = erp_sales_update_return_management($pdo, $returnId, $status, $reasonCode, $notes, $warehouseId > 0 ? $warehouseId : null, $currentUserId);
    $pdo->commit();

    return ['ok' => true, 'message' => 'Devolución ' . (string) ($return['return_number'] ?? '') . ' actualizada correctamente.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('ERP ventas update_return: ' . $e->getMessage());
    return ['ok' => false, 'error' => $e instanceof RuntimeException || $e instanceof InvalidArgumentException ? $e->getMessage() : 'No se pudo actualizar la devolución.'];
}
