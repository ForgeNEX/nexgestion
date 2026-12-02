<?php
/**
 * GOOGLE BUSINESS · tarea_delete — elimina definitivamente una tarea del
 * checklist (gb_tareas no lleva soft delete; para "quitar sin borrar" existe
 * el estado 'descartada'). La vista confirma antes con gbConfirm.
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_tareas.eliminar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo = $GLOBALS['pdo'];
$id  = (int)($_POST['id'] ?? 0);

$tarea = gb_fetch('gb_tareas', $id);
if (!$tarea) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La tarea no existe o ya fue eliminada.']);
}

$pdo->prepare('DELETE FROM gb_tareas WHERE id = ?')->execute([$id]);

return gb_action_respond(['ok' => true, 'id' => $id, 'msg' => 'Tarea «' . $tarea['titulo'] . '» eliminada.']);
