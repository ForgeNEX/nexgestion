<?php

declare(strict_types=1);

require_once __DIR__ . '/_geo_policy.php';
require_once __DIR__ . '/_validation.php';

function fichador_clock_geo_error(PDO $pdo, ?float $latitude, ?float $longitude, ?float $accuracy): ?string
{
    if (!fichador_valid_geo_point($latitude, $longitude, $accuracy)) {
        return 'Coordenadas o precisión inválidas.';
    }
    $stmt = $pdo->query('SELECT geolocation_required, max_accuracy_meters, geofence_enabled, geofence_center_lat, geofence_center_lng, geofence_radius_meters FROM time_clock_settings ORDER BY id ASC LIMIT 1');
    $policy = fichador_geo_policy_from_settings_row($stmt ? ($stmt->fetch(PDO::FETCH_ASSOC) ?: null) : null);
    if ($policy['geo_capture_required'] && ($latitude === null || $longitude === null)) {
        return 'La ubicación es obligatoria para fichar.';
    }
    if ($policy['accuracy_required'] && ($accuracy === null || ($policy['max_accuracy_meters'] > 0 && $accuracy > $policy['max_accuracy_meters']))) {
        return 'La precisión de ubicación es insuficiente.';
    }
    if ($policy['geofence_enabled']) {
        if ($policy['geofence_center_lat'] === null || $policy['geofence_center_lng'] === null || $policy['geofence_radius_meters'] <= 0 || $latitude === null || $longitude === null) {
            return 'La geocerca no está configurada para este fichaje.';
        }
        $latDelta = deg2rad($policy['geofence_center_lat'] - $latitude);
        $lngDelta = deg2rad($policy['geofence_center_lng'] - $longitude);
        $a = sin($latDelta / 2) ** 2
            + cos(deg2rad($latitude)) * cos(deg2rad($policy['geofence_center_lat'])) * sin($lngDelta / 2) ** 2;
        $distance = 6371000 * 2 * atan2(sqrt($a), sqrt(max(0.0, 1 - $a)));
        if ($distance > $policy['geofence_radius_meters']) {
            return 'El dispositivo está fuera de la geocerca permitida.';
        }
    }
    return null;
}
