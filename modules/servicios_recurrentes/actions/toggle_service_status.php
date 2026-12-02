<?php
require_once __DIR__ . '/_guard.php';
$guard = servicios_recurrentes_action_bootstrap(__FILE__, ['servicios_panel.editar'], ['POST']);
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
require_once __DIR__ . '/../helpers.php';

$serviceId = (int) ($_POST['service_id'] ?? 0);
$targetStatus = strtolower(trim((string) ($_POST['target_status'] ?? '')));
if ($serviceId <= 0 || !in_array($targetStatus, ['activo', 'cancelado'], true)) {
    return ['ok' => false, 'error' => 'Cambio de estado inválido.'];
}

try {
    $editorUserId = isset($current_user_id) ? (int) $current_user_id : 0;
    $stmt = $pdo->prepare('SELECT id, status FROM recurrent_services WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $serviceId]);
    $service = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$service) {
        return ['ok' => false, 'error' => 'El servicio indicado no existe.'];
    }
    $currentStatus = strtolower(trim((string) ($service['status'] ?? 'activo')));
    if ($currentStatus === $targetStatus) {
        return ['ok' => true];
    }

    $update = $pdo->prepare('
        UPDATE recurrent_services
        SET status = :status,
            updated_at = CURRENT_TIMESTAMP
        WHERE id = :id
    ');
    $update->execute([
        ':status' => $targetStatus,
        ':id' => $serviceId,
    ]);
    servicios_recurrentes_log_event($pdo, $serviceId, 'status_changed', [
        'old_status' => $currentStatus,
        'new_status' => $targetStatus,
    ], $editorUserId > 0 ? $editorUserId : null);

    return ['ok' => true];
} catch (Throwable $e) {
    error_log('Error toggle_service_status servicios_recurrentes: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo cambiar el estado del servicio.'];
}
