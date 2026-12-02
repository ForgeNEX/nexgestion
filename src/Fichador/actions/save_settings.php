<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/fichador/actions/save_settings.php - Guardar ajustes de horario del módulo fichador


/** @var PDO $pdo */
if (is_file(__DIR__ . '/../../../db.php')) {
    require_once __DIR__ . '/../../../db.php'; // core real; en preview el router ya provee $pdo
}
require_once __DIR__ . '/_schema.php';
require_once __DIR__ . '/_scheduler.php';
require_once __DIR__ . '/_audit.php';
require_once __DIR__ . '/_validation.php';

require_once __DIR__ . '/_guard.php';
$guard = fichador_action_bootstrap(__FILE__, ['fichador_admin.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

fichador_ensure_schema($pdo);

$updatedBy = isset($current_user_id) ? (int) $current_user_id : (int) ($_SESSION['user_id'] ?? 0);
$crmClockEnabled = isset($_POST['crm_clock_enabled']) && (int) $_POST['crm_clock_enabled'] === 1 ? 1 : 0;
$kioskClockEnabled = isset($_POST['kiosk_clock_enabled']) && (int) $_POST['kiosk_clock_enabled'] === 1 ? 1 : 0;
if ($crmClockEnabled === 0 && $kioskClockEnabled === 0) {
    return ['ok' => false, 'error' => 'Activa al menos un canal de fichaje.'];
}
$geolocationRequired = isset($_POST['geolocation_required']) && (int) $_POST['geolocation_required'] === 1 ? 1 : 0;
$workdayStart = trim((string) ($_POST['workday_start'] ?? '09:00'));
$workdayEnd = trim((string) ($_POST['workday_end'] ?? '18:00'));
$tolerance = (int) ($_POST['tolerance_minutes'] ?? 10);
$maxAccuracyMeters = (int) ($_POST['max_accuracy_meters'] ?? 150);
$geofenceEnabled = isset($_POST['geofence_enabled']) && (int) $_POST['geofence_enabled'] === 1 ? 1 : 0;
$geofenceCenterLatRaw = trim((string) ($_POST['geofence_center_lat'] ?? ''));
$geofenceCenterLngRaw = trim((string) ($_POST['geofence_center_lng'] ?? ''));
$geofenceRadiusMeters = (int) ($_POST['geofence_radius_meters'] ?? 150);
$autoCloseEnabled = isset($_POST['auto_close_enabled']) && (int) $_POST['auto_close_enabled'] === 1 ? 1 : 0;
$autoCloseTime = trim((string) ($_POST['auto_close_time'] ?? '23:40'));
$autoCloseDaysBack = (int) ($_POST['auto_close_days_back'] ?? 2);

if (!fichador_valid_time($workdayStart) || !fichador_valid_time($workdayEnd)) {
    return ['ok' => false, 'error' => 'Formato de hora inválido.'];
}
if ($tolerance < 0 || $tolerance > 240) {
    return ['ok' => false, 'error' => 'La tolerancia debe estar entre 0 y 240 minutos.'];
}
if ($maxAccuracyMeters < 5 || $maxAccuracyMeters > 5000) {
    return ['ok' => false, 'error' => 'La precisión máxima permitida debe estar entre 5 y 5000 metros.'];
}
if ($geofenceRadiusMeters < 10 || $geofenceRadiusMeters > 20000) {
    return ['ok' => false, 'error' => 'El radio de geocerca debe estar entre 10 y 20000 metros.'];
}
if (!fichador_valid_time($autoCloseTime)) {
    return ['ok' => false, 'error' => 'La hora de autocierre no es válida.'];
}
if ($autoCloseDaysBack < 1 || $autoCloseDaysBack > 14) {
    return ['ok' => false, 'error' => 'Los días de autocierre deben estar entre 1 y 14.'];
}

$geofenceCenterLat = null;
$geofenceCenterLng = null;
if ($geofenceCenterLatRaw !== '') {
    if (!is_numeric($geofenceCenterLatRaw)) {
        return ['ok' => false, 'error' => 'La latitud de geocerca no es válida.'];
    }
    $geofenceCenterLat = (float) $geofenceCenterLatRaw;
    if ($geofenceCenterLat < -90 || $geofenceCenterLat > 90) {
        return ['ok' => false, 'error' => 'La latitud de geocerca debe estar entre -90 y 90.'];
    }
}
if ($geofenceCenterLngRaw !== '') {
    if (!is_numeric($geofenceCenterLngRaw)) {
        return ['ok' => false, 'error' => 'La longitud de geocerca no es válida.'];
    }
    $geofenceCenterLng = (float) $geofenceCenterLngRaw;
    if ($geofenceCenterLng < -180 || $geofenceCenterLng > 180) {
        return ['ok' => false, 'error' => 'La longitud de geocerca debe estar entre -180 y 180.'];
    }
}
if ($geofenceEnabled === 1 && ($geofenceCenterLat === null || $geofenceCenterLng === null)) {
    return ['ok' => false, 'error' => 'Para activar geocerca debes indicar latitud y longitud del centro.'];
}

try {
    $pdo->beginTransaction();
    $beforeStmt = $pdo->query('SELECT * FROM time_clock_settings ORDER BY id ASC LIMIT 1');
    $beforeState = $beforeStmt ? ($beforeStmt->fetch(PDO::FETCH_ASSOC) ?: null) : null;

    $firstIdStmt = $pdo->query('SELECT id FROM time_clock_settings ORDER BY id ASC LIMIT 1');
    $settingsId = (int) ($firstIdStmt ? $firstIdStmt->fetchColumn() : 0);

    if ($settingsId > 0) {
        $updateStmt = $pdo->prepare('
            UPDATE time_clock_settings
            SET crm_clock_enabled = :crm_clock_enabled,
                kiosk_clock_enabled = :kiosk_clock_enabled,
                geolocation_required = :geolocation_required,
                workday_start = :workday_start,
                workday_end = :workday_end,
                tolerance_minutes = :tolerance_minutes,
                max_accuracy_meters = :max_accuracy_meters,
                geofence_enabled = :geofence_enabled,
                geofence_center_lat = :geofence_center_lat,
                geofence_center_lng = :geofence_center_lng,
                geofence_radius_meters = :geofence_radius_meters,
                auto_close_enabled = :auto_close_enabled,
                auto_close_time = :auto_close_time,
                auto_close_days_back = :auto_close_days_back,
                updated_by = :updated_by,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = :id
        ');
        $updateStmt->execute([
            ':crm_clock_enabled' => $crmClockEnabled,
            ':kiosk_clock_enabled' => $kioskClockEnabled,
            ':geolocation_required' => $geolocationRequired,
            ':workday_start' => $workdayStart,
            ':workday_end' => $workdayEnd,
            ':tolerance_minutes' => $tolerance,
            ':max_accuracy_meters' => $maxAccuracyMeters,
            ':geofence_enabled' => $geofenceEnabled,
            ':geofence_center_lat' => $geofenceCenterLat,
            ':geofence_center_lng' => $geofenceCenterLng,
            ':geofence_radius_meters' => $geofenceRadiusMeters,
            ':auto_close_enabled' => $autoCloseEnabled,
            ':auto_close_time' => $autoCloseTime,
            ':auto_close_days_back' => $autoCloseDaysBack,
            ':updated_by' => $updatedBy > 0 ? $updatedBy : null,
            ':id' => $settingsId,
        ]);
    } else {
        $insertStmt = $pdo->prepare('
            INSERT INTO time_clock_settings (
                crm_clock_enabled, kiosk_clock_enabled,
                geolocation_required, max_clock_drift_seconds, workday_start, workday_end, tolerance_minutes, max_accuracy_meters,
                geofence_enabled, geofence_center_lat, geofence_center_lng, geofence_radius_meters,
                auto_close_enabled, auto_close_time, auto_close_days_back, updated_by
            ) VALUES (
                :crm_clock_enabled, :kiosk_clock_enabled,
                :geolocation_required, 600, :workday_start, :workday_end, :tolerance_minutes, :max_accuracy_meters,
                :geofence_enabled, :geofence_center_lat, :geofence_center_lng, :geofence_radius_meters,
                :auto_close_enabled, :auto_close_time, :auto_close_days_back, :updated_by
            )
        ');
        $insertStmt->execute([
            ':crm_clock_enabled' => $crmClockEnabled,
            ':kiosk_clock_enabled' => $kioskClockEnabled,
            ':geolocation_required' => $geolocationRequired,
            ':workday_start' => $workdayStart,
            ':workday_end' => $workdayEnd,
            ':tolerance_minutes' => $tolerance,
            ':max_accuracy_meters' => $maxAccuracyMeters,
            ':geofence_enabled' => $geofenceEnabled,
            ':geofence_center_lat' => $geofenceCenterLat,
            ':geofence_center_lng' => $geofenceCenterLng,
            ':geofence_radius_meters' => $geofenceRadiusMeters,
            ':auto_close_enabled' => $autoCloseEnabled,
            ':auto_close_time' => $autoCloseTime,
            ':auto_close_days_back' => $autoCloseDaysBack,
            ':updated_by' => $updatedBy > 0 ? $updatedBy : null,
        ]);
    }

    if ($autoCloseEnabled === 1) {
        fichador_enqueue_scheduler_job($pdo, 10);
    }

    $afterStmt = $pdo->query('SELECT * FROM time_clock_settings ORDER BY id ASC LIMIT 1');
    $afterState = $afterStmt ? ($afterStmt->fetch(PDO::FETCH_ASSOC) ?: null) : null;
    fichador_audit_log(
        $pdo,
        'time_clock_settings',
        isset($afterState['id']) ? (string) $afterState['id'] : null,
        'save_settings',
        $beforeState,
        $afterState,
        'Actualización configuración fichador',
        $updatedBy > 0 ? $updatedBy : null
    );
    $pdo->commit();

    return ['ok' => true, 'error' => null];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Error al guardar ajustes de fichador: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudieron guardar los ajustes de fichador.'];
}
