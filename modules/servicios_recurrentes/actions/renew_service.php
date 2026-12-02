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

// modules/servicios_recurrentes/actions/renew_service.php

/** @var PDO $pdo */
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../helpers.php';

$serviceId = (int) ($_POST['service_id'] ?? 0);
if ($serviceId <= 0) {
    return ['ok' => false, 'error' => 'Servicio inválido para renovar.'];
}

try {
    $editorUserId = isset($current_user_id) ? (int) $current_user_id : 0;
    $stmt = $pdo->prepare('
        SELECT s.id, s.client_id, s.service_name, s.expires_at, s.renewal_days, s.created_by, s.status
        FROM recurrent_services
        s
        WHERE s.id = :id
        LIMIT 1
    ');
    $stmt->execute([':id' => $serviceId]);
    $service = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$service) {
        return ['ok' => false, 'error' => 'El servicio no existe.'];
    }
    if (strtolower((string) ($_POST['force_status'] ?? '')) === 'cancelado' || strtolower((string) ($service['status'] ?? 'activo')) === 'cancelado') {
        return ['ok' => false, 'error' => 'Reactiva el servicio antes de renovarlo.'];
    }

    $renewalDays = max(1, (int) ($service['renewal_days'] ?? 365));
    $baseTs = strtotime((string) ($service['expires_at'] ?? ''));
    if ($baseTs === false) {
        $baseTs = time();
    }
    $newExpiryTs = strtotime('+' . $renewalDays . ' days', $baseTs);
    if ($newExpiryTs === false) {
        return ['ok' => false, 'error' => 'No se pudo calcular el nuevo vencimiento.'];
    }

    $update = $pdo->prepare('
        UPDATE recurrent_services
        SET expires_at = :expires_at,
            status = :status,
            updated_at = CURRENT_TIMESTAMP
        WHERE id = :id
    ');
    $update->execute([
        ':expires_at' => date('Y-m-d', $newExpiryTs),
        ':status' => 'activo',
        ':id' => $serviceId,
    ]);
    servicios_recurrentes_log_event($pdo, $serviceId, 'renewed', [
        'old_expires_at' => (string) ($service['expires_at'] ?? ''),
        'new_expires_at' => date('Y-m-d', $newExpiryTs),
        'renewal_days' => $renewalDays,
    ], $editorUserId > 0 ? $editorUserId : null);

    if (isset($gestor_modulos) && method_exists($gestor_modulos, 'do_hook')) {
        $gestor_modulos->do_hook('servicios_recurrentes.service.renewed', [
            'service_id' => $serviceId,
            'client_id' => (int) ($service['client_id'] ?? 0),
            'service_name' => (string) ($service['service_name'] ?? ''),
            'old_expires_at' => (string) ($service['expires_at'] ?? ''),
            'new_expires_at' => date('Y-m-d', $newExpiryTs),
            'created_by_user_id' => (int) ($service['created_by'] ?? 0),
        ]);
    }

    return ['ok' => true];
} catch (Throwable $e) {
    error_log('Error renew_service: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo renovar el servicio.'];
}
