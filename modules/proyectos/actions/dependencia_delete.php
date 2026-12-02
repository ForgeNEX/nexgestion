<?php
/**
 * PROYECTOS · actions/dependencia_delete.php — elimina la dependencia
 * tarea_id → depende_de_id. Audita con acción 'dependencia'.
 */

require_once __DIR__ . '/_guard.php';
$__g = proyectos_action_bootstrap(__FILE__, ['proyectos_cronograma.editar'], ['POST']);
if (!$__g['ok']) {
    return ['ok' => false, 'msg' => (string)($__g['error'] ?? 'Acceso denegado.'), 'type' => 'error'];
}

require_once __DIR__ . '/../includes/helpers.php';

$pdo       = $GLOBALS['pdo'];
$tareaId   = (int)($_POST['tarea_id'] ?? 0);
$dependeId = (int)($_POST['depende_de_id'] ?? 0);

$t = $tareaId > 0 ? pj_fetch('pj_tareas', $tareaId) : null;
if (!$t) {
    return ['ok' => false, 'msg' => 'La tarea no existe.', 'type' => 'error'];
}

try {
    $st = $pdo->prepare('DELETE FROM pj_dependencias WHERE tarea_id = ? AND depende_de_id = ?');
    $st->execute([$tareaId, $dependeId]);
    if ($st->rowCount() === 0) {
        return ['ok' => false, 'msg' => 'Esa dependencia no existía.', 'type' => 'error'];
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al eliminar la dependencia: ' . $e->getMessage(), 'type' => 'error'];
}

$d = pj_fetch('pj_tareas', $dependeId);
pj_audit((int)$t['proyecto_id'], 'pj_tareas', $tareaId, 'dependencia', 'depende_de',
    '«' . ($d['titulo'] ?? ('#' . $dependeId)) . '» (#' . $dependeId . ')', null);

return ['ok' => true, 'type' => 'success',
        'msg' => 'Dependencia eliminada: «' . $t['titulo'] . '» ya no espera a «' . ($d['titulo'] ?? ('#' . $dependeId)) . '».'];
