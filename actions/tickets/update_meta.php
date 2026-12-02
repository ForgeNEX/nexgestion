<?php
/** @var PDO $pdo */
use App\Application\Service\TicketService;

$ticketId = (int) ($_POST['ticket_id'] ?? $_POST['id'] ?? 0);
$actorId = isset($current_user_id) ? (int) $current_user_id : (int) ($_SESSION['user_id'] ?? 0);
$payload = [
    'created_by_user_id' => (int) ($_POST['created_by_user_id'] ?? 0),
    'department' => trim((string) ($_POST['department'] ?? '')),
    'priority' => strtolower(trim((string) ($_POST['priority'] ?? ''))),
];

$service = new TicketService($pdo);
$result = $service->updateMeta($ticketId, $payload, $actorId);
if (!($result['ok'] ?? false)) {
    return ['ok' => false, 'error' => (string) ($result['error'] ?? 'No se pudo actualizar el ticket.')];
}

return ['ok' => true, 'error' => null] + (array) ($result['data'] ?? []);
