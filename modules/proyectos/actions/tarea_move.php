<?php
/**
 * PROYECTOS · actions/tarea_move.php — drag&drop del kanban: id + estado destino.
 * Igual que tarea_estado pero pensado para fetch JSON puro (SIN cabecera
 * HX-Request): devuelve ['ok'=>true,'estado'=>...] y el router lo emite como JSON.
 */

require_once __DIR__ . '/_guard.php';
$__g = proyectos_action_bootstrap(__FILE__, ['proyectos_cronograma.editar'], ['POST']);
if (!$__g['ok']) {
    return ['ok' => false, 'msg' => (string)($__g['error'] ?? 'Acceso denegado.'), 'type' => 'error'];
}

require_once __DIR__ . '/../includes/plan.php';

$pdo    = $GLOBALS['pdo'];
$now    = date('Y-m-d H:i:s');
$id     = (int)($_POST['id'] ?? 0);
$estado = (string)($_POST['estado'] ?? '');

if (!isset(pj_estados_tarea()[$estado])) {
    return ['ok' => false, 'msg' => 'Estado destino no válido.', 'type' => 'error'];
}
$t = $id > 0 ? pj_fetch('pj_tareas', $id) : null;
if (!$t) {
    return ['ok' => false, 'msg' => 'La tarea no existe.', 'type' => 'error'];
}
if ($t['estado'] === $estado) {
    return ['ok' => true, 'estado' => $estado]; // sin cambios (soltada en su columna)
}

try {
    if ($estado === 'hecho') {
        $pdo->prepare('UPDATE pj_tareas SET estado=?, avance=100, completada_at=?, updated_at=? WHERE id=?')
            ->execute([$estado, $now, $now, $id]);
    } else {
        $pdo->prepare('UPDATE pj_tareas SET estado=?, completada_at=NULL, updated_at=? WHERE id=?')
            ->execute([$estado, $now, $id]);
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al mover la tarea: ' . $e->getMessage(), 'type' => 'error'];
}

pj_audit((int)$t['proyecto_id'], 'pj_tareas', $id, 'estado', 'estado', $t['estado'], $estado);
if (!empty($t['parent_id'])) {
    pj_recalc_avance_tarea($pdo, (int)$t['parent_id']);
}

return ['ok' => true, 'estado' => $estado,
        'msg' => '«' . $t['titulo'] . '» → ' . pj_estados_tarea()[$estado]['label'] . '.'];
