<?php
declare(strict_types=1);

/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/_task_utils.php';

$taskId = (int) ($_GET['task_id'] ?? 0);
if ($taskId <= 0) {
    return ['ok' => false, 'error' => 'ID de tarea no válido.', 'items' => [], 'stats' => ['total' => 0, 'done' => 0, 'percent' => 0]];
}
if (!tareas_entity_exists($pdo, 'tasks', $taskId)) {
    return ['ok' => false, 'error' => 'La tarea no existe.', 'items' => [], 'stats' => ['total' => 0, 'done' => 0, 'percent' => 0]];
}
if (!tareas_table_exists($pdo, 'task_subtasks')) {
    return ['ok' => false, 'error' => 'Subtareas no disponibles en este entorno.', 'items' => [], 'stats' => ['total' => 0, 'done' => 0, 'percent' => 0]];
}

try {
    $stmt = $pdo->prepare('SELECT id, title, is_done, sort_order FROM task_subtasks WHERE task_id = :task_id ORDER BY sort_order ASC, id ASC');
    $stmt->execute([':task_id' => $taskId]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $items = [];
    foreach ($rows as $row) {
        $items[] = [
            'id' => (int) ($row['id'] ?? 0),
            'title' => (string) ($row['title'] ?? ''),
            'is_done' => ((int) ($row['is_done'] ?? 0)) === 1,
            'sort_order' => (int) ($row['sort_order'] ?? 0),
        ];
    }
    $stats = tareas_subtasks_stats($pdo, $taskId);
    return ['ok' => true, 'error' => null, 'items' => $items, 'stats' => $stats];
} catch (Throwable $e) {
    error_log('subtasks list error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudieron cargar las subtareas.', 'items' => [], 'stats' => ['total' => 0, 'done' => 0, 'percent' => 0]];
}

