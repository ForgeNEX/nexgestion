<?php
require_once __DIR__ . '/_guard.php';
$guard = hospitality_ops_action_bootstrap(__FILE__, ['hospitality_ops_accesos.gestionar', 'hospitality_ops_estancias.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';
hos_bootstrap($pdo);

$reservationId = (int) ($_POST['reservation_id'] ?? 0);
if ($reservationId <= 0) {
    return ['ok' => false, 'error' => 'Reserva no válida para generar accesos.'];
}

$result = hos_provision_access_bundle($pdo, $reservationId);
if (($result['ok'] ?? false) === true) {
    $bundleId = (int) (($result['bundle']['id'] ?? 0));
    $deviceCount = $bundleId > 0 ? count(hos_fetch_access_bundle_items($pdo, $bundleId)) : 0;
    return ['ok' => true, 'message' => 'Acceso generado en ' . $deviceCount . ' ' . ($deviceCount === 1 ? 'cerradura configurada.' : 'cerraduras configuradas.')];
}

return [
    'ok' => false,
    'error' => (string) ($result['error'] ?? 'No se pudo generar el acceso TTLock.'),
];
