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

// modules/time_tracker/actions/stop.php
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/_common.php';

$userId = time_tracker_resolve_user_id();
$entryId = (int) ($_POST['entry_id'] ?? 0);
$endNote = trim((string) ($_POST['end_note'] ?? ''));

if ($userId <= 0) {
    return ['ok' => false, 'error' => 'Usuario no identificado.'];
}

try {
    time_tracker_ensure_schema($pdo);
    $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));

    if ($entryId > 0) {
        $stmt = $pdo->prepare("SELECT id, start_at FROM mod_time_entries WHERE id = ? AND user_id = ? AND status = 'running'");
        $stmt->execute([$entryId, $userId]);
        $entry = $stmt->fetch(PDO::FETCH_ASSOC);
    } else {
        $entry = false;
    }

    if (!$entry) {
        $stmt = $pdo->prepare("SELECT id, start_at FROM mod_time_entries WHERE user_id = ? AND status = 'running' ORDER BY id DESC LIMIT 1");
        $stmt->execute([$userId]);
        $entry = $stmt->fetch(PDO::FETCH_ASSOC);
    }

    if (!$entry) {
        return ['ok' => false, 'error' => 'Cronómetro no encontrado o ya detenido.'];
    }

    $entryId = (int) ($entry['id'] ?? 0);
    if ($entryId <= 0) {
        return ['ok' => false, 'error' => 'Cronómetro no encontrado o ya detenido.'];
    }

    if ($driver === 'sqlite') {
        $stmtDur = $pdo->prepare("SELECT CAST(strftime('%s', 'now') AS INTEGER) - CAST(strftime('%s', start_at) AS INTEGER) FROM mod_time_entries WHERE id = ? LIMIT 1");
    } else {
        $stmtDur = $pdo->prepare("SELECT TIMESTAMPDIFF(SECOND, start_at, NOW()) FROM mod_time_entries WHERE id = ? LIMIT 1");
    }
    $stmtDur->execute([$entryId]);
    $durSec = max(0, (int) ($stmtDur->fetchColumn() ?: 0));

    $update = $pdo->prepare("
        UPDATE mod_time_entries 
        SET end_at = CURRENT_TIMESTAMP, duration_sec = ?, end_note = ?, status = 'stopped'
        WHERE id = ? AND user_id = ? AND status = 'running'
    ");
    $update->execute([$durSec, $endNote !== '' ? $endNote : null, $entryId, $userId]);

    if ($update->rowCount() < 1) {
        return ['ok' => false, 'error' => 'Cronómetro no encontrado o ya detenido.'];
    }

    return ['ok' => true];
} catch (Throwable $e) {
    error_log('Error stop timer: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'Error al detener el cronómetro.'];
}
