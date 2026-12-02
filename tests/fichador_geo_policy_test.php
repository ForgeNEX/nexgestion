<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/Fichador/actions/_geo_policy.php';

$failures = [];

$optionalPolicy = fichador_geo_policy_from_settings_row([
    'geolocation_required' => 0,
    'geofence_enabled' => 0,
    'max_accuracy_meters' => 150,
]);
if ($optionalPolicy['geo_capture_required'] !== false) {
    $failures[] = 'Sin geolocalizacion obligatoria ni geocerca, la captura no debe ser obligatoria.';
}
if ($optionalPolicy['accuracy_required'] !== false) {
    $failures[] = 'Sin geolocalizacion obligatoria ni geocerca, la precision no debe bloquear.';
}

$requiredPolicy = fichador_geo_policy_from_settings_row([
    'geolocation_required' => 1,
    'geofence_enabled' => 0,
    'max_accuracy_meters' => 150,
]);
if ($requiredPolicy['geo_capture_required'] !== true || $requiredPolicy['accuracy_required'] !== true) {
    $failures[] = 'Con geolocalizacion obligatoria activa, la captura y la precision deben exigirse.';
}

$geofencePolicy = fichador_geo_policy_from_settings_row([
    'geolocation_required' => 0,
    'geofence_enabled' => 1,
    'max_accuracy_meters' => 150,
]);
if ($geofencePolicy['geo_capture_required'] !== true || $geofencePolicy['accuracy_required'] !== true) {
    $failures[] = 'Con geocerca activa, la captura y la precision deben exigirse aunque la geo no sea obligatoria.';
}

$clockAction = file_get_contents(__DIR__ . '/../src/Fichador/actions/clock.php');
if ($clockAction === false || strpos($clockAction, "\$accuracyRequired && \$maxAccuracyMeters > 0 && \$accuracy !== null && \$accuracy > \$maxAccuracyMeters") === false) {
    $failures[] = 'clock.php debe limitar el control de precision a la politica efectiva.';
}

$mobileAdapter = file_get_contents(__DIR__ . '/../src/Fichador/api/staff_mobile.php');
if ($mobileAdapter === false || strpos($mobileAdapter, "\$policy['accuracy_required'] && \$accuracy !== null && \$policy['max_accuracy_meters'] > 0 && \$accuracy > \$policy['max_accuracy_meters']") === false) {
    $failures[] = 'staff_mobile.php debe limitar el control de precision a la politica efectiva.';
}

$panelView = file_get_contents(__DIR__ . '/../src/Fichador/views/panel.php');
if ($panelView === false || strpos($panelView, "data-geo-reason") === false) {
    $failures[] = 'panel.php debe exponer el motivo efectivo de geolocalizacion para alinear la UI con el backend.';
}

if ($failures !== []) {
    fwrite(STDERR, "Fichador geo policy test failures:\n");
    foreach ($failures as $failure) {
        fwrite(STDERR, ' - ' . $failure . "\n");
    }
    exit(1);
}

fwrite(STDOUT, "Fichador geo policy assertions passed.\n");
