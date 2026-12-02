<?php
/**
 * PROYECTOS · actions/iniciativa_delete.php — Elimina una iniciativa. Las
 * tareas, hitos y listas de la iniciativa NO se borran: quedan con
 * iniciativa_id NULL (contrato del spec). Audita la eliminación.
 */
require_once __DIR__ . '/_guard.php';
$__boot = proyectos_action_bootstrap(__FILE__, ['proyectos_detalle.eliminar']);
if (!$__boot['ok']) {
    return ['ok' => false, 'type' => 'error', 'msg' => (string)($__boot['error'] ?? 'Acceso denegado.')];
}
require_once __DIR__ . '/../includes/helpers.php';
$pdo = $GLOBALS['pdo'];

$id  = (int)($_POST['id'] ?? 0);
$ini = $id > 0 ? pj_fetch('pj_iniciativas', $id) : null;
if (!$ini) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Iniciativa no encontrada.'];
}
$pid = (int)$ini['proyecto_id'];

try {
    $pdo->prepare('UPDATE pj_tareas SET iniciativa_id = NULL WHERE iniciativa_id = ?')->execute([$id]);
    $pdo->prepare('UPDATE pj_hitos  SET iniciativa_id = NULL WHERE iniciativa_id = ?')->execute([$id]);
    $pdo->prepare('UPDATE pj_listas SET iniciativa_id = NULL WHERE iniciativa_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM pj_iniciativas WHERE id = ?')->execute([$id]);
    pj_audit($pid, 'pj_iniciativas', $id, 'eliminar', 'nombre', $ini['nombre'], null);
} catch (Throwable $e) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Error al eliminar la iniciativa: ' . $e->getMessage()];
}

return ['ok' => true, 'type' => 'success', 'msg' => 'Iniciativa «' . (string)$ini['nombre'] . '» eliminada. Sus tareas e hitos se conservan sin iniciativa.'];
