<?php
require_once __DIR__ . '/_guard.php';
$guard = hospitality_ops_action_bootstrap(__FILE__, ['hospitality_ops_accesos.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';
hos_bootstrap($pdo);

$propertyId = hos_primary_property_id($pdo);
$unitId = (int) ($_POST['unit_id'] ?? 0);
$providerKey = trim((string) ($_POST['provider_key'] ?? 'manual'));
$deviceRole = trim((string) ($_POST['device_role'] ?? 'unit'));
$deviceLabel = trim((string) ($_POST['device_label'] ?? ''));
$externalDeviceId = trim((string) ($_POST['external_device_id'] ?? ''));
$isActive = isset($_POST['is_active']) ? 1 : 0;

if ($propertyId <= 0 || $unitId <= 0 || $deviceLabel === '') {
    return ['ok' => false, 'error' => 'Alojamiento, habitación y etiqueta del dispositivo son obligatorias.'];
}
if (!isset(hos_access_provider_options()[$providerKey])) {
    $providerKey = 'manual';
}
if (!isset(hos_access_device_role_options()[$deviceRole])) {
    $deviceRole = 'unit';
}

$unit = hos_fetch_unit($pdo, $unitId);
if (!$unit || (int) $unit['property_id'] !== $propertyId) {
    return ['ok' => false, 'error' => 'La unidad seleccionada no pertenece a la propiedad indicada.'];
}

try {
    $stmt = $pdo->prepare("
        INSERT INTO res_access_devices (
            property_id, unit_id, provider_key, device_role, device_label, external_device_id, is_active
        ) VALUES (?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([$propertyId, $unitId, $providerKey, $deviceRole, $deviceLabel, $externalDeviceId !== '' ? $externalDeviceId : null, $isActive]);

    hos_log_access_event($pdo, [
        'access_device_id' => (int) $pdo->lastInsertId(),
        'log_type' => 'device_created',
        'provider_key' => $providerKey,
        'message' => 'Dispositivo registrado manualmente.',
    ]);

    return ['ok' => true, 'message' => 'Dispositivo de acceso creado correctamente.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo crear el dispositivo de acceso.'];
}
