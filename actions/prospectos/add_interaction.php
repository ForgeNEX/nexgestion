<?php
/** @var PDO $pdo */
use App\Application\Service\ProspectService;

$prospectId = (int) ($_POST['prospect_id'] ?? 0);
$service = new ProspectService($pdo);
$result = $service->addInteraction($prospectId, $_POST, isset($current_user_id) ? (int) $current_user_id : 0);
if (!($result['ok'] ?? false)) {
    return ['ok' => false, 'error' => (string) ($result['error'] ?? 'No se pudo registrar la interacción.')];
}
return ['ok' => true, 'error' => null, 'message' => (string) ($result['message'] ?? 'Interacción registrada.')];
