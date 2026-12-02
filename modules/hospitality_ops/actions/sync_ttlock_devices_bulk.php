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
$devices = hos_fetch_access_devices($pdo, [
    'property_id' => $propertyId,
    'provider_key' => 'ttlock',
]);

if (!$devices) {
    return ['ok' => false, 'error' => 'No hay dispositivos TTLock para sincronizar en el contexto actual.'];
}

$endMs = (int) round(microtime(true) * 1000);
$startMs = $endMs - (7 * 24 * 60 * 60 * 1000);
$okCount = 0;
$failCount = 0;

foreach ($devices as $device) {
    $lockId = (int) ($device['external_device_id'] ?? 0);
    if ($lockId <= 0) {
        $failCount++;
        hos_log_access_event($pdo, [
            'access_device_id' => (int) $device['id'],
            'log_type' => 'ttlock_bulk_sync_skipped',
            'provider_key' => 'ttlock',
            'message' => 'Sincronización masiva omitida: dispositivo sin lockId remoto.',
        ]);
        continue;
    }

    $records = hos_ttlock_list_lock_records($pdo, $lockId, $startMs, $endMs, 1, 20);
    if (($records['ok'] ?? false) !== true) {
        $failCount++;
        hos_log_access_event($pdo, [
            'access_device_id' => (int) $device['id'],
            'log_type' => 'ttlock_bulk_sync_failed',
            'provider_key' => 'ttlock',
            'message' => 'Sincronización masiva TTLock fallida: ' . (string) ($records['error'] ?? 'sin detalle'),
            'payload_json' => $records,
        ]);
        continue;
    }

    $list = is_array($records['data']['list'] ?? null) ? $records['data']['list'] : [];
    $okCount++;
    hos_log_access_event($pdo, [
        'access_device_id' => (int) $device['id'],
        'log_type' => 'ttlock_bulk_sync_ok',
        'provider_key' => 'ttlock',
        'message' => 'Sincronización masiva TTLock correcta. Registros recibidos: ' . count($list) . '.',
        'payload_json' => [
            'lock_id' => $lockId,
            'total' => (int) ($records['data']['total'] ?? count($list)),
            'records' => $list,
        ],
    ]);
}

return ['ok' => true, 'message' => 'Sync masiva TTLock completada. OK: ' . $okCount . ' · Fallos: ' . $failCount . '.'];
