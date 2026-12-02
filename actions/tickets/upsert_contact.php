<?php
/** @var PDO $pdo */
use App\Application\Service\TicketService;

$ticketId = (int) ($_POST['ticket_id'] ?? 0);
$target = strtolower(trim((string) ($_POST['target'] ?? '')));
$linkByEmail = (int) ($_POST['link_by_email'] ?? 0) === 1;
$service = new TicketService($pdo);
$result = $service->upsertContact($ticketId, $target, $linkByEmail);
if (!($result['ok'] ?? false)) {
    return ['ok' => false, 'error' => (string) ($result['error'] ?? 'No se pudo crear o vincular el contacto.')];
}
return $result['data'] + ['ok' => true];
