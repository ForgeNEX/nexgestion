<?php
/** @var PDO $pdo */
use App\Application\Service\TicketService;

$ticketId = (int) ($_POST['ticket_id'] ?? 0);
$tagId = (int) ($_POST['tag_id'] ?? 0);
$service = new TicketService($pdo);
$result = $service->unassignTag($ticketId, $tagId);
if (!($result['ok'] ?? false)) {
    return ['ok' => false, 'error' => (string) ($result['error'] ?? 'No se pudo quitar la etiqueta.')];
}
return ['ok' => true, 'error' => null];
