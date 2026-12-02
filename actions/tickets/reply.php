<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://www.forgenex.com | info@forgenex.com)
 */

use App\Application\Service\TicketService;

$ticketId = (int) ($_POST['ticket_id'] ?? 0);
$message = trim((string) ($_POST['message'] ?? ''));
$closeAfterReply = (int) ($_POST['close_after_reply'] ?? 0) === 1;
$userId = isset($current_user_id) ? (int) $current_user_id : 0;

$service = new TicketService($pdo);
$result = $service->reply($ticketId, $message, $userId, $closeAfterReply);
if (!($result['ok'] ?? false)) {
    return ['ok' => false, 'error' => (string) ($result['error'] ?? 'Error al guardar la respuesta.')];
}
$_GET['id'] = $ticketId;
return ['ok' => true];
