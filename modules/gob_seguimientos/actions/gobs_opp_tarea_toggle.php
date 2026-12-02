<?php
/** NEX Obras · gob_seguimientos — Marca/desmarca completada una tarea de oportunidad (gob_opp_tareas). */
require_once __DIR__ . '/_guard.php';
$__guard = gob_seguimientos_action_bootstrap(__FILE__, ['gobs_pipeline.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) return gob_action_respond(['ok' => false, 'msg' => 'Tarea no válida.', 'type' => 'error']);

try {
    $pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
    gobs_opp_tareas_ensure($pdo);
    $st = $pdo->prepare('SELECT * FROM gob_opp_tareas WHERE id = ?');
    $st->execute([$id]);
    $t = $st->fetch(PDO::FETCH_ASSOC);
    if (!$t) return gob_action_respond(['ok' => false, 'msg' => 'La tarea no existe.', 'type' => 'error']);
    $nueva = $t['completada'] ? 0 : 1;
    $pdo->prepare('UPDATE gob_opp_tareas SET completada = ? WHERE id = ?')->execute([$nueva, $id]);
} catch (Throwable $e) {
    return gob_action_respond(['ok' => false, 'msg' => 'Error al actualizar la tarea: ' . $e->getMessage(), 'type' => 'error']);
}

return gob_action_respond(['ok' => true, 'completada' => (bool)$nueva]);
