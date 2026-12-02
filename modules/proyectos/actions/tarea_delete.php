<?php
/**
 * PROYECTOS · actions/tarea_delete.php — elimina una tarea + sus subtareas +
 * las dependencias de ambas (en las dos direcciones). Las horas asociadas NO
 * se borran: se desvinculan (tarea_id = NULL) para conservar el histórico.
 * Audita y devuelve flash.
 */

require_once __DIR__ . '/_guard.php';
$__g = proyectos_action_bootstrap(__FILE__, ['proyectos_cronograma.eliminar'], ['POST']);
if (!$__g['ok']) {
    return ['ok' => false, 'msg' => (string)($__g['error'] ?? 'Acceso denegado.'), 'type' => 'error'];
}

require_once __DIR__ . '/../includes/plan.php';

$pdo = $GLOBALS['pdo'];
$id  = (int)($_POST['id'] ?? 0);

$tarea = $id > 0 ? pj_fetch('pj_tareas', $id) : null;
if (!$tarea) {
    return ['ok' => false, 'msg' => 'La tarea no existe.', 'type' => 'error'];
}
$pid      = (int)$tarea['proyecto_id'];
$parentId = (int)($tarea['parent_id'] ?? 0) ?: null;

try {
    $st = $pdo->prepare('SELECT id FROM pj_tareas WHERE parent_id = ?');
    $st->execute([$id]);
    $ids = array_merge([$id], array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)));
    $ph  = implode(',', array_fill(0, count($ids), '?'));

    $pdo->beginTransaction();
    // Las horas quedan (histórico) pero desvinculadas de la tarea eliminada
    $pdo->prepare("UPDATE pj_horas SET tarea_id = NULL WHERE tarea_id IN ($ph)")->execute($ids);
    // Dependencias en ambas direcciones (de la tarea y hacia la tarea)
    $pdo->prepare("DELETE FROM pj_dependencias WHERE tarea_id IN ($ph) OR depende_de_id IN ($ph)")->execute(array_merge($ids, $ids));
    $pdo->prepare("DELETE FROM pj_tareas WHERE id IN ($ph)")->execute($ids);
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    return ['ok' => false, 'msg' => 'Error al eliminar la tarea: ' . $e->getMessage(), 'type' => 'error'];
}

pj_audit($pid, 'pj_tareas', $id, 'eliminar', null, $tarea['titulo'],
    count($ids) > 1 ? 'Eliminada con ' . (count($ids) - 1) . ' subtarea(s)' : null);

if ($parentId !== null) {
    pj_recalc_avance_tarea($pdo, $parentId);
}

$nSubs = count($ids) - 1;
return ['ok' => true, 'type' => 'success',
        'msg' => 'Tarea «' . $tarea['titulo'] . '» eliminada' . ($nSubs > 0 ? ' junto con ' . $nSubs . ' subtarea' . ($nSubs === 1 ? '' : 's') : '') . '. Las horas registradas se conservan en el histórico.'];
