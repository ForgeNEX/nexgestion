<?php
require_once __DIR__ . '/_guard.php';
$guard = servicios_recurrentes_action_bootstrap(__FILE__, ['servicios_admin.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/servicios_recurrentes/actions/save_settings.php

/** @var PDO $pdo */
require_once __DIR__ . '/../../../db.php';

$warningDays = (int) ($_POST['warning_days'] ?? 30);
if ($warningDays < 1 || $warningDays > 365) {
    return ['ok' => false, 'error' => 'El umbral de aviso debe estar entre 1 y 365 días.'];
}

try {
    $existing = $pdo->query('SELECT id FROM recurrent_service_settings ORDER BY id ASC LIMIT 1');
    $id = (int) ($existing ? $existing->fetchColumn() : 0);

    if ($id > 0) {
        $update = $pdo->prepare('
            UPDATE recurrent_service_settings
            SET warning_days = :warning_days,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = :id
        ');
        $update->execute([
            ':warning_days' => $warningDays,
            ':id' => $id,
        ]);
    } else {
        $insert = $pdo->prepare('
            INSERT INTO recurrent_service_settings (warning_days, created_at, updated_at)
            VALUES (:warning_days, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
        ');
        $insert->execute([':warning_days' => $warningDays]);
    }

    return ['ok' => true];
} catch (Throwable $e) {
    error_log('Error save_settings servicios_recurrentes: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la configuración de servicios.'];
}
