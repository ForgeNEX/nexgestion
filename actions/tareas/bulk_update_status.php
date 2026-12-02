<?php
/**
 * Cambia el estado de una selección visible de tareas.
 *
 * La selección la mantiene CoreList; este adaptador únicamente valida el
 * payload y delega la autorización por tarea en TaskService.
 */

declare(strict_types=1);

use App\Application\Service\TaskService;

$rawTaskIds = $_POST['task_ids'] ?? [];
if (!is_array($rawTaskIds)) {
    $rawTaskIds = [];
}
$taskIds = array_values(array_unique(array_filter(array_map(
    static fn(mixed $id): int => (int) $id,
    $rawTaskIds
), static fn(int $id): bool => $id > 0)));

if ($taskIds === []) {
    return ['ok' => false, 'error' => 'Selecciona al menos una tarea.'];
}

$service = new TaskService($pdo);
return $service->updateStatusBulk(
    $taskIds,
    trim((string) ($_POST['status'] ?? '')),
    (int) ($_SESSION['user_id'] ?? 0)
);
