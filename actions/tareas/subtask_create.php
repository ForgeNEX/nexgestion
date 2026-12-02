<?php
declare(strict_types=1);

/** @var PDO $pdo */
use App\Application\Service\TaskService;

$taskId = (int) ($_POST['task_id'] ?? 0);
$title = trim((string) ($_POST['title'] ?? ''));
$service = new TaskService($pdo);
$actorUserId = isset($current_user_id) ? (int) $current_user_id : (int) ($_SESSION['user_id'] ?? 0);
$result = $service->createSubtask($taskId, $title, $actorUserId);
if (!($result['ok'] ?? false)) {
    return ['ok' => false, 'error' => (string) ($result['error'] ?? 'No se pudo crear la subtarea.')];
}
return ['ok' => true, 'error' => null];
