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
$lockId = trim((string) ($_POST['lock_id'] ?? ''));
$lockName = trim((string) ($_POST['lock_name'] ?? ''));
$lockAlias = trim((string) ($_POST['lock_alias'] ?? ''));
$deviceRole = trim((string) ($_POST['device_role'] ?? 'unit'));
$isActive = isset($_POST['is_active']) ? 1 : 0;

if ($propertyId <= 0 || $unitId <= 0 || $lockId === '') {
    return ['ok' => false, 'error' => 'Alojamiento, habitación y lockId TTLock son obligatorios.'];
}
if (!isset(hos_access_device_role_options()[$deviceRole])) {
    $deviceRole = 'unit';
}

$unit = hos_fetch_unit($pdo, $unitId);
if (!$unit || (int) $unit['property_id'] !== $propertyId) {
    return ['ok' => false, 'error' => 'La unidad seleccionada no pertenece a la propiedad indicada.'];
}

$label = $lockAlias !== '' ? $lockAlias : ($lockName !== '' ? $lockName : ('TTLock ' . $lockId));
$existing = hos_fetch_access_device_by_provider_external($pdo, 'ttlock', $lockId);

try {
    if ($existing) {
        $stmt = $pdo->prepare("
            UPDATE res_access_devices
            SET property_id = ?, unit_id = ?, device_role = ?, device_label = ?, is_active = ?, updated_at = CURRENT_TIMESTAMP
            WHERE id = ?
        ");
        $stmt->execute([$propertyId, $unitId, $deviceRole, $label, $isActive, (int) $existing['id']]);
        $deviceId = (int) $existing['id'];
        $logType = 'ttlock_device_mapped';
        $message = 'Lock TTLock remapeado a unidad local.';
    } else {
        $stmt = $pdo->prepare("
            INSERT INTO res_access_devices (
                property_id, unit_id, provider_key, device_role, device_label, external_device_id, is_active
            ) VALUES (?, ?, 'ttlock', ?, ?, ?, ?)
        ");
        $stmt->execute([$propertyId, $unitId, $deviceRole, $label, $lockId, $isActive]);
        $deviceId = (int) $pdo->lastInsertId();
        $logType = 'ttlock_device_imported';
        $message = 'Lock TTLock importado y asociado a unidad local.';
    }

    hos_log_access_event($pdo, [
        'access_device_id' => $deviceId,
        'log_type' => $logType,
        'provider_key' => 'ttlock',
        'message' => $message,
        'payload_json' => [
            'lock_id' => $lockId,
            'lock_name' => $lockName,
            'lock_alias' => $lockAlias,
            'property_id' => $propertyId,
            'unit_id' => $unitId,
        ],
    ]);

    $_GET['show_ttlock_locks'] = '1';

    return ['ok' => true, 'message' => $existing ? 'Lock TTLock remapeado correctamente.' : 'Lock TTLock importado correctamente.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo importar el lock TTLock.'];
}
