<?php
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../../db.php';

$service = new \App\Booking\BookingResourceService($pdo);
$result = $service->deleteResource((int) ($_POST['id'] ?? 0));

return [
    'ok' => (bool) ($result['ok'] ?? false),
    'error' => $result['ok'] ?? false ? null : (string) ($result['error'] ?? 'Error al eliminar la mesa/recurso.'),
];
