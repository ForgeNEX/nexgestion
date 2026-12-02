<?php
/**
 * PROYECTOS · actions/tarea_avance.php — fija el % de avance manual (0-100)
 * de una tarea. Rechazado si la tarea tiene avance_auto=1 y subtareas (en ese
 * caso el % lo calcula el motor). Audita el cambio. JSON-friendly.
 */

require_once __DIR__ . '/_guard.php';
$__g = proyectos_action_bootstrap(__FILE__, ['proyectos_cronograma.editar'], ['POST']);
if (!$__g['ok']) {
    return ['ok' => false, 'msg' => (string)($__g['error'] ?? 'Acceso denegado.'), 'type' => 'error'];
}

require_once __DIR__ . '/../includes/plan.php';

$pdo    = $GLOBALS['pdo'];
$id     = (int)($_POST['id'] ?? 0);
$avance = max(0, min(100, (int)($_POST['avance'] ?? -1)));
if (!isset($_POST['avance']) || !is_numeric($_POST['avance'])) {
    return ['ok' => false, 'msg' => 'Indica un % de avance entre 0 y 100.', 'type' => 'error'];
}

$t = $id > 0 ? pj_fetch('pj_tareas', $id) : null;
if (!$t) {
    return ['ok' => false, 'msg' => 'La tarea no existe.', 'type' => 'error'];
}

try {
    $st = $pdo->prepare('SELECT COUNT(*) FROM pj_tareas WHERE parent_id = ?');
    $st->execute([$id]);
    if ((int)$st->fetchColumn() > 0 && (int)$t['avance_auto'] === 1) {
        return ['ok' => false, 'type' => 'error',
                'msg' => 'El avance de esta tarea se calcula automáticamente desde sus subtareas.'];
    }
    $pdo->prepare('UPDATE pj_tareas SET avance = ?, updated_at = ? WHERE id = ?')
        ->execute([$avance, date('Y-m-d H:i:s'), $id]);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al actualizar el avance: ' . $e->getMessage(), 'type' => 'error'];
}

pj_audit((int)$t['proyecto_id'], 'pj_tareas', $id, 'editar', 'avance', $t['avance'] . '%', $avance . '%');
if (!empty($t['parent_id'])) {
    pj_recalc_avance_tarea($pdo, (int)$t['parent_id']);
}

return ['ok' => true, 'type' => 'success', 'avance' => $avance,
        'msg' => 'Avance de «' . $t['titulo'] . '» actualizado al ' . $avance . '%.'];
