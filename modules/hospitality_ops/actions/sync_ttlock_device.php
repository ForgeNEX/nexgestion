<?php
require_once __DIR__ . '/_guard.php';
$guard = hospitality_ops_action_bootstrap(__FILE__, ['hospitality_ops_accesos.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';
hos_bootstrap($pdo);

$id = (int) ($_POST['id'] ?? 0);
if ($id <= 0) {
    return ['ok' => false, 'error' => 'Dispositivo no válido para sincronizar.'];
}

$device = hos_fetch_access_device($pdo, $id);
if (!$device) {
    return ['ok' => false, 'error' => 'El dispositivo indicado no existe.'];
}
if ((string) ($device['provider_key'] ?? '') !== 'ttlock') {
    return ['ok' => false, 'error' => 'Solo los dispositivos TTLock se pueden sincronizar contra la API remota.'];
}

$lockId = (int) ($device['external_device_id'] ?? 0);
if ($lockId <= 0) {
    return ['ok' => false, 'error' => 'El dispositivo TTLock necesita `external_device_id` con el lockId remoto.'];
}
return hos_sync_ttlock_device_records($pdo, $device, 7);
