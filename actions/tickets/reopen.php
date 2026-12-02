<?php
/** @var PDO $pdo */
use App\Application\Service\TicketService;

$ticketId = (int) ($_POST['id'] ?? 0);
$service = new TicketService($pdo);
$result = $service->reopen($ticketId);
if (!($result['ok'] ?? false)) {
    return ['ok' => false, 'error' => (string) ($result['error'] ?? 'Error al reabrir el ticket.')];
}
return ['ok' => true, 'error' => null];
