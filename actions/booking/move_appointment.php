<?php
declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../src/Application/Service/BookingService.php';

$service = new \App\Application\Service\BookingService($pdo);
$result = $service->moveAppointment((int) ($_POST['id'] ?? 0), (string) ($_POST['start_at'] ?? ''));

return [
    'ok' => (bool) ($result['ok'] ?? false),
    'error' => $result['ok'] ?? false ? null : (string) ($result['error'] ?? 'No se pudo reprogramar la cita.'),
    'message' => $result['ok'] ?? false ? (string) ($result['message'] ?? 'Cita reprogramada.') : null,
];
