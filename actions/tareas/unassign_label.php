<?php
/**
 * Quita una etiqueta de una tarea.
 */

/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';

$taskId = (int) ($_POST['task_id'] ?? 0);
$labelId = (int) ($_POST['label_id'] ?? 0);

if ($taskId <= 0 || $labelId <= 0) {
    return ['ok' => false, 'error' => 'Datos inválidos para quitar etiqueta.'];
}

try {
    $stmt = $pdo->prepare('DELETE FROM task_label_assignments WHERE task_id = :task_id AND label_id = :label_id');
    $stmt->execute([
        ':task_id' => $taskId,
        ':label_id' => $labelId,
    ]);
    return ['ok' => true, 'error' => null];
} catch (Throwable $e) {
    error_log('Error unassign_label tarea: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo quitar la etiqueta.'];
}

