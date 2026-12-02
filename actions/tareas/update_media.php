<?php
declare(strict_types=1);

/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/_task_utils.php';

$taskId = (int) ($_POST['id'] ?? 0);
$mediaId = max(0, (int) ($_POST['media_id'] ?? 0));
$actorUserId = isset($current_user_id) ? (int) $current_user_id : (int) ($_SESSION['user_id'] ?? 0);

if ($taskId <= 0 || !tareas_entity_exists($pdo, 'tasks', $taskId)) {
    return ['ok' => false, 'error' => 'La tarea indicada no existe.'];
}
$memberError = tareas_requerir_miembro_operativo($pdo, $taskId, $actorUserId);
if ($memberError !== null) {
    return ['ok' => false, 'error' => $memberError];
}
if ($mediaId > 0 && !tareas_entity_exists($pdo, 'core_media', $mediaId)) {
    return ['ok' => false, 'error' => 'El archivo seleccionado no existe.'];
}
if (!tareas_column_exists($pdo, 'tasks', 'media_id')) {
    return ['ok' => false, 'error' => 'Esta instalación todavía no admite adjuntos en tareas.'];
}

try {
    $stmt = $pdo->prepare('UPDATE tasks SET media_id = :media_id, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
    $stmt->execute([':id' => $taskId, ':media_id' => $mediaId > 0 ? $mediaId : null]);
    return ['ok' => true, 'error' => null, 'media_id' => $mediaId];
} catch (Throwable $e) {
    error_log('Error al vincular medio de tarea: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo vincular el archivo a la tarea.'];
}
