<?php
/**
 * Asigna una etiqueta a una tarea.
 */

/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';

$taskId = (int) ($_POST['task_id'] ?? 0);
$labelId = (int) ($_POST['label_id'] ?? 0);

if ($taskId <= 0 || $labelId <= 0) {
    return ['ok' => false, 'error' => 'Datos inválidos para asignar etiqueta.'];
}

try {
    $checkTask = $pdo->prepare('SELECT COUNT(*) FROM tasks WHERE id = :id');
    $checkTask->execute([':id' => $taskId]);
    if ((int) $checkTask->fetchColumn() <= 0) {
        return ['ok' => false, 'error' => 'La tarea no existe.'];
    }

    $checkLabel = $pdo->prepare('SELECT COUNT(*) FROM task_labels WHERE id = :id');
    $checkLabel->execute([':id' => $labelId]);
    if ((int) $checkLabel->fetchColumn() <= 0) {
        return ['ok' => false, 'error' => 'La etiqueta no existe.'];
    }

    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'sqlite') {
        $stmt = $pdo->prepare('INSERT OR IGNORE INTO task_label_assignments (task_id, label_id) VALUES (:task_id, :label_id)');
    } else {
        $stmt = $pdo->prepare('INSERT INTO task_label_assignments (task_id, label_id) VALUES (:task_id, :label_id) ON DUPLICATE KEY UPDATE id = id');
    }
    $stmt->execute([
        ':task_id' => $taskId,
        ':label_id' => $labelId,
    ]);

    return ['ok' => true, 'error' => null];
} catch (Throwable $e) {
    error_log('Error assign_label tarea: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo asignar la etiqueta.'];
}

