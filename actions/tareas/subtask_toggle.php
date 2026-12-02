<?php
declare(strict_types=1);

/** @var PDO $pdo */
use App\Application\Service\TaskService;

$subtaskId = (int) ($_POST['subtask_id'] ?? 0);
$checkedRaw = (string) ($_POST['checked'] ?? '');
$isDone = in_array($checkedRaw, ['1', 'true', 'on', 'yes'], true) ? 1 : 0;
$taskId = (int) ($_POST['task_id'] ?? 0);
if ($taskId <= 0 && $subtaskId > 0) {
    $stmtFind = $pdo->prepare('SELECT task_id FROM task_subtasks WHERE id = :id LIMIT 1');
    $stmtFind->execute([':id' => $subtaskId]);
    $taskId = (int) ($stmtFind->fetchColumn() ?: 0);
}
$service = new TaskService($pdo);
$actorUserId = isset($current_user_id) ? (int) $current_user_id : (int) ($_SESSION['user_id'] ?? 0);
$result = $service->updateSubtask($taskId, $subtaskId, $isDone === 1, null, $actorUserId);
if (!($result['ok'] ?? false)) {
    return ['ok' => false, 'error' => (string) ($result['error'] ?? 'No se pudo actualizar la subtarea.')];
}
return ['ok' => true, 'error' => null];
