<?php
require_once __DIR__ . '/_guard.php';
$guard = time_tracker_action_bootstrap(__FILE__, ['time_tracker_panel.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/time_tracker/actions/start.php
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/_common.php';

$userId = time_tracker_resolve_user_id();
$clientId = (int) ($_POST['client_id'] ?? 0);
$prospectId = (int) ($_POST['prospect_id'] ?? 0);
$startNote = trim((string) ($_POST['start_note'] ?? ''));

if ($userId <= 0) {
    return ['ok' => false, 'error' => 'Usuario no identificado.'];
}

try {
    time_tracker_ensure_schema($pdo);

    if ($prospectId > 0) {
        $clientId = 0;
    }

    // Solo un cronómetro activo por usuario
    $stmt = $pdo->prepare("SELECT id FROM mod_time_entries WHERE user_id = ? AND status = 'running' LIMIT 1");
    $stmt->execute([$userId]);
    if ($stmt->fetchColumn()) {
        return ['ok' => false, 'error' => 'Ya tienes un cronómetro activo. Debes detenerlo antes de iniciar otro.'];
    }

    $insert = $pdo->prepare("
        INSERT INTO mod_time_entries (user_id, client_id, prospect_id, start_at, start_note, status, created_at)
        VALUES (?, ?, ?, CURRENT_TIMESTAMP, ?, 'running', CURRENT_TIMESTAMP)
    ");
    $insert->execute([
        $userId,
        $clientId > 0 ? $clientId : null,
        $prospectId > 0 ? $prospectId : null,
        $startNote !== '' ? $startNote : null,
    ]);

    return ['ok' => true];
} catch (Throwable $e) {
    error_log('Error start timer: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'Error al iniciar el cronómetro.'];
}
