<?php
require_once __DIR__ . '/_guard.php';
$guard = workflow_planner_action_bootstrap(__FILE__, ['workflow_planner_canvas.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * Action: trigger_task
 * Simula el disparo de una tarea en el CRM desde un nodo del workflow.
 */

header('Content-Type: application/json');

$projectId = $_POST['project_id'] ?? null;
$taskTitle = $_POST['title'] ?? 'Tarea desde Workflow';
$assignedTo = $_POST['assigned_to'] ?? null;

// En un entorno real, aquí se llamaría al servicio de tareas del core
// $coreTasks->create([...]);

echo json_encode([
    'ok' => true, 
    'message' => "Tarea '$taskTitle' creada y asignada correctamente en el CRM.",
    'project_id' => $projectId
]);
exit;
