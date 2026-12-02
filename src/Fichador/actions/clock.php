<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/fichador/actions/clock.php - Registrar fichaje de entrada/salida del usuario autenticado

/** @var PDO $pdo */
if (is_file(__DIR__ . '/../../../db.php')) {
    require_once __DIR__ . '/../../../db.php'; // core real; en preview el router ya provee $pdo
}

require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/_schema.php';
require_once __DIR__ . '/_identity.php';
require_once __DIR__ . '/_geo_policy.php';
require_once __DIR__ . '/_validation.php';
require_once __DIR__ . '/_clock_persistence.php';
require_once __DIR__ . '/_channel_policy.php';
$guard = fichador_action_bootstrap(__FILE__, ['fichador_panel.fichar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

fichador_ensure_schema($pdo);
if (!fichador_clock_channel_enabled($pdo, 'crm')) {
    return ['ok' => false, 'error' => 'El fichaje desde CRM está desactivado.'];
}

$userId = isset($current_user_id) ? (int) $current_user_id : (int) ($_SESSION['user_id'] ?? 0);
if ($userId <= 0) {
    return ['ok' => false, 'error' => 'No hay sesión de usuario activa.'];
}

$clockType = strtolower(trim((string) ($_POST['clock_type'] ?? '')));
if (!in_array($clockType, ['in', 'out', 'break_start', 'break_end'], true)) {
    return ['ok' => false, 'error' => 'Tipo de fichaje inválido.'];
}
$identityCheck = fichador_require_legal_identity($pdo, $userId);
if (!$identityCheck['ok'] || !is_array($identityCheck['identity'])) {
    return ['ok' => false, 'error' => $identityCheck['error']];
}
$identitySnapshot = fichador_legal_identity_snapshot($identityCheck['identity']);

$latitudeRaw = trim((string) ($_POST['latitude'] ?? ''));
$longitudeRaw = trim((string) ($_POST['longitude'] ?? ''));
$accuracyRaw = trim((string) ($_POST['accuracy_meters'] ?? ''));
$timezone = trim((string) ($_POST['timezone'] ?? ''));
$notes = trim((string) ($_POST['notes'] ?? ''));

$latitude = null;
$longitude = null;
$accuracy = null;
if (($latitudeRaw !== '' && !is_numeric($latitudeRaw))
    || ($longitudeRaw !== '' && !is_numeric($longitudeRaw))
    || ($accuracyRaw !== '' && !is_numeric($accuracyRaw))) {
    return ['ok' => false, 'error' => 'Las coordenadas o la precisión GPS no son válidas.'];
}
if ($latitudeRaw !== '' && is_numeric($latitudeRaw)) {
    $latitude = (float) $latitudeRaw;
}
if ($longitudeRaw !== '' && is_numeric($longitudeRaw)) {
    $longitude = (float) $longitudeRaw;
}
if ($accuracyRaw !== '' && is_numeric($accuracyRaw)) {
    $accuracy = (float) $accuracyRaw;
}
if (!fichador_valid_geo_point($latitude, $longitude, $accuracy)) {
    return ['ok' => false, 'error' => 'Las coordenadas o la precisión GPS no son válidas.'];
}

$timezone = $timezone !== '' ? mb_substr($timezone, 0, 64, 'UTF-8') : 'UTC';
$notes = $notes !== '' ? mb_substr($notes, 0, 500, 'UTF-8') : null;
$sourceIp = isset($_SERVER['REMOTE_ADDR']) ? mb_substr((string) $_SERVER['REMOTE_ADDR'], 0, 64, 'UTF-8') : null;
$userAgent = isset($_SERVER['HTTP_USER_AGENT']) ? mb_substr((string) $_SERVER['HTTP_USER_AGENT'], 0, 255, 'UTF-8') : null;

try {
    $settingsStmt = $pdo->query('
        SELECT geolocation_required, max_accuracy_meters, geofence_enabled, geofence_center_lat, geofence_center_lng, geofence_radius_meters
        FROM time_clock_settings
        ORDER BY id ASC
        LIMIT 1
    ');
    $settingsRow = $settingsStmt ? $settingsStmt->fetch(PDO::FETCH_ASSOC) : null;
    $geoPolicy = fichador_geo_policy_from_settings_row(is_array($settingsRow) ? $settingsRow : null);
    $geolocationRequired = $geoPolicy['geolocation_required'];
    $maxAccuracyMeters = $geoPolicy['max_accuracy_meters'];
    $geofenceEnabled = $geoPolicy['geofence_enabled'];
    $geofenceCenterLat = $geoPolicy['geofence_center_lat'];
    $geofenceCenterLng = $geoPolicy['geofence_center_lng'];
    $geofenceRadiusMeters = $geoPolicy['geofence_radius_meters'];
    $geoCaptureRequired = $geoPolicy['geo_capture_required'];
    $accuracyRequired = $geoPolicy['accuracy_required'];
} catch (PDOException $e) {
    $geolocationRequired = false;
    $maxAccuracyMeters = 0;
    $geofenceEnabled = false;
    $geofenceCenterLat = null;
    $geofenceCenterLng = null;
    $geofenceRadiusMeters = 0;
    $geoCaptureRequired = false;
    $accuracyRequired = false;
}

if ($geoCaptureRequired && ($latitude === null || $longitude === null)) {
    return ['ok' => false, 'error' => 'Debes permitir geolocalización para fichar.'];
}
if ($accuracyRequired && $accuracy === null) {
    return ['ok' => false, 'error' => 'No se recibió precisión GPS. Activa ubicación precisa e inténtalo de nuevo.'];
}
if ($accuracyRequired && $maxAccuracyMeters > 0 && $accuracy !== null && $accuracy > $maxAccuracyMeters) {
    return ['ok' => false, 'error' => 'La precisión de ubicación es insuficiente (' . (int) round($accuracy) . 'm). Máximo permitido: ' . $maxAccuracyMeters . 'm.'];
}
if ($geofenceEnabled && $geofenceCenterLat !== null && $geofenceCenterLng !== null && $geofenceRadiusMeters > 0 && $latitude !== null && $longitude !== null) {
    $earthRadius = 6371000.0;
    $latFrom = deg2rad($latitude);
    $lngFrom = deg2rad($longitude);
    $latTo = deg2rad($geofenceCenterLat);
    $lngTo = deg2rad($geofenceCenterLng);
    $latDelta = $latTo - $latFrom;
    $lngDelta = $lngTo - $lngFrom;
    $a = sin($latDelta / 2) * sin($latDelta / 2)
        + cos($latFrom) * cos($latTo) * sin($lngDelta / 2) * sin($lngDelta / 2);
    $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
    $distanceMeters = $earthRadius * $c;
    if ($distanceMeters > $geofenceRadiusMeters) {
        return ['ok' => false, 'error' => 'Estás fuera del perímetro permitido para fichar. Distancia actual: ' . (int) round($distanceMeters) . 'm (radio: ' . $geofenceRadiusMeters . 'm).'];
    }
}

try {
    $result = fichador_record_clock_entry($pdo, $userId, $clockType, [
        'legal_name_snapshot' => $identitySnapshot['name'],
        'legal_document_snapshot' => $identitySnapshot['document'],
        'legal_identity_version' => 1,
        'entry_source' => 'web',
        'timezone' => $timezone,
        'latitude' => $latitude,
        'longitude' => $longitude,
        'accuracy_meters' => $accuracy,
        'source_ip' => $sourceIp,
        'user_agent' => $userAgent,
        'notes' => $notes,
        'new_shift' => isset($_POST['new_shift']) && (int) $_POST['new_shift'] === 1 ? 1 : 0,
    ]);
    return ['ok' => ($result['ok'] ?? false) === true, 'error' => $result['error'] ?? null];
} catch (Throwable $e) {
    error_log('Error al fichar: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo registrar el fichaje.'];
}
