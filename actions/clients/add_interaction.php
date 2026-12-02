<?php
/** @var PDO $pdo */
use App\Application\Service\ClientService;

$clientId = (int) ($_POST['client_id'] ?? 0);
$userId = isset($current_user_id) ? (int) $current_user_id : 0;

$service = new ClientService($pdo);
$result = $service->addInteraction($clientId, $_POST, $userId);
if (!($result['ok'] ?? false)) {
    return ['ok' => false, 'error' => (string) ($result['error'] ?? 'No se pudo registrar la interacción.')];
}
return ['ok' => true, 'error' => null, 'message' => (string) ($result['message'] ?? 'Interacción registrada.')];
