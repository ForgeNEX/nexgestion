<?php
declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../src/Application/Service/BookingService.php';

$service = new \App\Application\Service\BookingService($pdo);
$result = $service->deleteAppointment(
    (int) ($_POST['id'] ?? 0),
    (int) ($_POST['reservation_id'] ?? 0)
);

return [
    'ok' => (bool) ($result['ok'] ?? false),
    'error' => $result['ok'] ?? false ? null : (string) ($result['error'] ?? 'No se pudo eliminar la cita.'),
    'message' => $result['ok'] ?? false ? (string) ($result['message'] ?? 'Cita eliminada.') : null,
];
