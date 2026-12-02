<?php
/** @var PDO $pdo */
use App\Application\Service\ProspectService;

$interactionId = (int) ($_POST['interaction_id'] ?? 0);
$prospectId = (int) ($_POST['prospect_id'] ?? 0);
$userId = isset($current_user_id) ? (int) $current_user_id : 0;

$service = new ProspectService($pdo);
$result = $service->interactionToTask($prospectId, $interactionId, $userId);
if (!($result['ok'] ?? false)) {
    return ['ok' => false, 'error' => (string) ($result['error'] ?? 'No se pudo crear la tarea desde la interacción.'), 'result_type' => 'interaction_to_task'];
}
return [
    'ok' => true,
    'error' => null,
    'message' => (string) ($result['message'] ?? 'Interacción convertida en tarea.'),
    'result_type' => 'interaction_to_task',
    'task_id' => (int) (($result['data']['task_id'] ?? 0)),
];
