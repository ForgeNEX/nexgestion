<?php
/** NEX Obras · gob_seguimientos — Elimina una tarea de oportunidad (gob_opp_tareas). */
require_once __DIR__ . '/_guard.php';
$__guard = gob_seguimientos_action_bootstrap(__FILE__, ['gobs_pipeline.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) return gob_action_respond(['ok' => false, 'msg' => 'Tarea no válida.', 'type' => 'error']);

try {
    $pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
    gobs_opp_tareas_ensure($pdo);
    $pdo->prepare('DELETE FROM gob_opp_tareas WHERE id = ?')->execute([$id]);
} catch (Throwable $e) {
    return gob_action_respond(['ok' => false, 'msg' => 'No se pudo eliminar la tarea: ' . $e->getMessage(), 'type' => 'error']);
}

return gob_action_respond(['ok' => true, 'msg' => 'Tarea eliminada.', 'type' => 'success']);
