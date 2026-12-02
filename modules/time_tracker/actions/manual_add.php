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

// modules/time_tracker/actions/manual_add.php
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/_common.php';

$userId = time_tracker_resolve_user_id();
$clientId = (int) ($_POST['client_id'] ?? 0);
$prospectId = (int) ($_POST['prospect_id'] ?? 0);
$startAtRaw = trim((string) ($_POST['start_at'] ?? ''));
$endAtRaw = trim((string) ($_POST['end_at'] ?? ''));
$durationRaw = trim((string) ($_POST['duration'] ?? ''));
$startNote = trim((string) ($_POST['start_note'] ?? ''));

if ($userId <= 0) {
    return ['ok' => false, 'error' => 'Usuario no identificado.'];
}

if ($prospectId > 0) {
    $clientId = 0;
}

if ($startAtRaw === '') {
    return ['ok' => false, 'error' => 'La fecha de inicio es obligatoria.'];
}

$startAt = str_replace('T', ' ', $startAtRaw);
$startTs = strtotime($startAt);
if ($startTs === false) {
    return ['ok' => false, 'error' => 'Fecha/hora de inicio inválida.'];
}

$durSec = 0;
$endTs = false;

if ($endAtRaw !== '') {
    $endAt = str_replace('T', ' ', $endAtRaw);
    $endTs = strtotime($endAt);
    if ($endTs === false) {
        return ['ok' => false, 'error' => 'Fecha/hora de fin inválida.'];
    }
    $durSec = $endTs - $startTs;
} else {
    // Parse manual duration string like "1h 30m"
    $normalized = preg_replace('/\s+/', '', strtolower($durationRaw));
    if (preg_match_all('/(\d+)([hms])/', $normalized, $matches, PREG_SET_ORDER)) {
        foreach ($matches as $part) {
            $val = (int)$part[1];
            if ($part[2] === 'h') $durSec += $val * 3600;
            if ($part[2] === 'm') $durSec += $val * 60;
            if ($part[2] === 's') $durSec += $val;
        }
    }
    
    if ($durSec <= 0) {
        return ['ok' => false, 'error' => 'Debes indicar hora de fin o una duración válida (ej: 1h 30m).'];
    }
    $endTs = $startTs + $durSec;
}

if ($durSec <= 0 || $endTs <= $startTs) {
    return ['ok' => false, 'error' => 'La duración o fecha final debe ser posterior al inicio.'];
}

$startAtSql = date('Y-m-d H:i:s', $startTs);
$endAtSql = date('Y-m-d H:i:s', $endTs);

try {
    time_tracker_ensure_schema($pdo);

    $insert = $pdo->prepare("
        INSERT INTO mod_time_entries (user_id, client_id, prospect_id, start_at, end_at, duration_sec, start_note, status, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, 'stopped', CURRENT_TIMESTAMP)
    ");
    $insert->execute([
        $userId,
        $clientId > 0 ? $clientId : null,
        $prospectId > 0 ? $prospectId : null,
        $startAtSql,
        $endAtSql,
        $durSec,
        $startNote !== '' ? $startNote : null,
    ]);

    return ['ok' => true];
} catch (Throwable $e) {
    error_log('Error manual_add time: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'Error al registrar el tiempo manual.'];
}
