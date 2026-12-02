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
    return ['ok' => false, 'error' => 'Dispositivo no válido para reparación.'];
}

$device = hos_fetch_access_device($pdo, $id);
if (!$device) {
    return ['ok' => false, 'error' => 'El dispositivo indicado no existe.'];
}
if ((string) ($device['provider_key'] ?? '') !== 'ttlock') {
    return ['ok' => false, 'error' => 'Solo los dispositivos TTLock admiten reparación guiada.'];
}

$sync = hos_sync_ttlock_device_records($pdo, $device, 7);
$reconcile = hos_reconcile_ttlock_device_credentials($pdo, $device);
$audit = hos_build_ttlock_device_audit($pdo, $device);
$recommendations = hos_ttlock_audit_recommendations($audit);
$autoSentReservations = [];
$autoSentCount = 0;
$credentials = hos_fetch_access_credentials($pdo, [
    'access_device_id' => (int) ($device['id'] ?? 0),
    'provider_key' => 'ttlock',
]);
foreach ($credentials as $row) {
    $reservationId = (int) ($row['reservation_id'] ?? 0);
    if ($reservationId <= 0 || isset($autoSentReservations[$reservationId])) {
        continue;
    }
    $autoSentReservations[$reservationId] = true;
    $autoSend = hos_handle_access_change_after_repair($pdo, $reservationId);
    if (($autoSend['sent'] ?? false) === true) {
        $autoSentCount++;
    }
}

hos_log_access_event($pdo, [
    'access_device_id' => $id,
    'log_type' => 'ttlock_repair_run',
    'provider_key' => 'ttlock',
    'message' => 'Reparación guiada TTLock ejecutada. Sync: ' . (($sync['ok'] ?? false) ? 'ok' : 'error') . ' · Conciliación: ' . (($reconcile['ok'] ?? false) ? 'ok' : 'error') . '.',
    'payload_json' => [
        'sync' => $sync,
        'reconcile' => $reconcile,
        'audit' => $audit,
        'recommendations' => $recommendations,
    ],
]);

$remaining = (int) ($audit['local_missing_remote'] ?? 0) + (int) ($audit['remote_missing_local'] ?? 0) + (int) ($audit['local_without_external'] ?? 0) + (int) ($audit['status_mismatch'] ?? 0);
$ok = (($sync['ok'] ?? false) === true) && (($reconcile['ok'] ?? false) === true);
$message = 'Reparación TTLock ejecutada. '
    . 'Sync: ' . (($sync['ok'] ?? false) ? 'ok' : 'falló') . ' · '
    . 'Conciliación: ' . (($reconcile['ok'] ?? false) ? 'ok' : 'falló') . ' · '
    . 'Descuadres restantes: ' . $remaining . '.';

if ($remaining > 0) {
    $message .= ' Sugerencias: ' . hos_ttlock_audit_recommendations_label($recommendations) . '.';
}
if ($autoSentCount > 0) {
    $message .= ' Avisos `access_changed` enviados automáticamente: ' . $autoSentCount . '.';
}

return [
    'ok' => $ok,
    'message' => $message,
    'error' => $ok ? '' : trim(implode(' ', array_filter([
        (string) ($sync['error'] ?? ''),
        (string) ($reconcile['error'] ?? ''),
    ]))),
];
