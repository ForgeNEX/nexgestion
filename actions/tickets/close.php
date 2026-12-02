<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://www.forgenex.com | info@forgenex.com)
 */

use App\Application\Service\TicketService;

$ticketId = (int) ($_POST['id'] ?? 0);
$service = new TicketService($pdo);
$result = $service->close($ticketId);
if (!($result['ok'] ?? false)) {
    return ['ok' => false, 'error' => (string) ($result['error'] ?? 'Error al cerrar el ticket.')];
}
$_GET['id'] = $ticketId;
return ['ok' => true];
