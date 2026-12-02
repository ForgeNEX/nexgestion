<?php
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../../db.php';

$service = new \App\Booking\BookingResourceService($pdo);
$result = $service->assignReservationResource(
    (int) ($_POST['legacy_appointment_id'] ?? 0),
    (int) ($_POST['resource_id'] ?? 0)
);

return [
    'ok' => (bool) ($result['ok'] ?? false),
    'error' => $result['ok'] ?? false ? null : (string) ($result['error'] ?? 'Error al asignar la mesa/recurso.'),
];
