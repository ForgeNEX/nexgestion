<?php
/** @var PDO $pdo */
use App\Application\Service\TicketService;

require_once __DIR__ . '/../../src/Tickets/ticket_bulk_selection.php';

try {
    $selection = tickets_bulk_selection_from_payload($pdo, $_POST, (int) ($current_user_id ?? ($_SESSION['user_id'] ?? 0)));
} catch (InvalidArgumentException $error) {
    return ['ok' => false, 'error' => $error->getMessage()];
}

$service = new TicketService($pdo);
$result = $service->reopenTickets($selection['ids']);
if (!($result['ok'] ?? false)) {
    return ['ok' => false, 'error' => (string) ($result['error'] ?? 'Error al reabrir los tickets.')];
}

return ['ok' => true, 'error' => null, 'affected' => (int) (($result['data']['affected'] ?? 0)), 'status' => 'open', 'scope' => $selection['scope']];
