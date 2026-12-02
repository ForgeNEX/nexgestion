<?php
declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../src/Application/Service/CalendarService.php';

$user = auth_get_current_user($pdo);
$service = new \App\Application\Service\CalendarService($pdo);
$result = $service->createBookingBlock($_POST, (int) ($user['id'] ?? 0));

return [
    'ok' => (bool) ($result['ok'] ?? false),
    'error' => $result['ok'] ?? false ? null : (string) ($result['error'] ?? 'No se pudo crear el bloqueo.'),
    'message' => $result['ok'] ?? false ? (string) ($result['message'] ?? 'Bloqueo creado.') : null,
];
