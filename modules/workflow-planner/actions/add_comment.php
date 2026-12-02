<?php
require_once __DIR__ . '/_guard.php';
$guard = workflow_planner_action_bootstrap(__FILE__, ['workflow_planner_canvas.comentar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * Action: add_comment
 * Añade un comentario a un nodo específico del proyecto.
 */

header('Content-Type: application/json');

$projectId = $_POST['project_id'] ?? null;
$nodeId = $_POST['node_id'] ?? null;
$comment = $_POST['comment'] ?? null;
$userId = $_SESSION['user_id'] ?? null;

if (!$projectId || !$comment) {
    echo json_encode(['ok' => false, 'message' => 'Faltan datos para el comentario.']);
    exit;
}

try {
    $stmt = $pdo->prepare("INSERT INTO mod_wf_comments (project_id, node_id, user_id, comment) VALUES (?, ?, ?, ?)");
    $success = $stmt->execute([$projectId, $nodeId, $userId, $comment]);

    if ($success) {
        echo json_encode(['ok' => true, 'message' => 'Comentario añadido.']);
    } else {
        echo json_encode(['ok' => false, 'message' => 'Error al guardar comentario.']);
    }
} catch (Exception $e) {
    echo json_encode(['ok' => false, 'message' => 'Error DB: ' . $e->getMessage()]);
}
exit;
