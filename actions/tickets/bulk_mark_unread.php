<?php
/** @var PDO $pdo */
use App\Application\Service\TicketService;

$actorId = isset($current_user_id) ? (int) $current_user_id : (int) ($_SESSION['user_id'] ?? 0);
require_once __DIR__ . '/../../src/Tickets/ticket_bulk_selection.php';
try {
    $selection = tickets_bulk_selection_from_payload($pdo, $_POST, $actorId);
} catch (InvalidArgumentException $error) {
    return ['ok' => false, 'error' => $error->getMessage()];
}
$service = new TicketService($pdo);
$result = $service->markTicketsUnread($selection['ids'], $actorId);
if (!($result['ok'] ?? false)) {
    return ['ok' => false, 'error' => (string) ($result['error'] ?? 'Error al marcar los tickets como no leídos.')];
}

return ['ok' => true, 'error' => null, 'affected' => (int) (($result['data']['affected'] ?? 0)), 'read' => false, 'scope' => $selection['scope']];
