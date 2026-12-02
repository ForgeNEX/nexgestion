<?php
require_once __DIR__ . '/_guard.php';
$guard = workflow_planner_action_bootstrap(__FILE__, ['workflow_planner_canvas.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * Action: save_canvas
 * Guarda el JSON del lienzo en la base de datos.
 */

header('Content-Type: application/json');

$projectId = (int) ($_GET['project_id'] ?? 0);
$clientId = (int) ($_GET['client_id'] ?? 0);
$data = $_POST['data'] ?? null;

if (!$data) {
    echo json_encode(['ok' => false, 'message' => 'Faltan parámetros obligatorios.']);
    exit;
}

try {
    $success = false;
    if ($projectId > 0) {
        $stmt = $pdo->prepare("UPDATE mod_wf_projects SET canvas_data = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
        $success = $stmt->execute([$data, $projectId]);
    } else {
        $title = 'Workflow ' . date('Y-m-d H:i');
        $createdBy = (int) ($_SESSION['user_id'] ?? 0) ?: null;
        $stmt = $pdo->prepare("INSERT INTO mod_wf_projects (client_id, title, canvas_data, status, created_by) VALUES (?, ?, ?, 'active', ?)");
        $success = $stmt->execute([$clientId > 0 ? $clientId : 0, $title, $data, $createdBy]);
        if ($success) {
            $projectId = (int) $pdo->lastInsertId();
        }
    }

    if ($success) {
        echo json_encode(['ok' => true, 'project_id' => $projectId, 'message' => 'Lienzo guardado correctamente.']);
    } else {
        echo json_encode(['ok' => false, 'message' => 'No se pudo guardar el lienzo.']);
    }
} catch (Exception $e) {
    echo json_encode(['ok' => false, 'message' => 'Error de base de datos: ' . $e->getMessage()]);
}
exit;
