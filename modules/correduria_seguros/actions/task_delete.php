<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_calendario.eliminar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * TAREAS · eliminación definitiva (cs_tasks no tiene deleted_at, así que no
 * pasa por la papelera) + auditoría.
 */
require_once __DIR__ . '/../includes/helpers.php';

cs_require('eliminar');
$id = (int)($_POST['id'] ?? 0);
$t = cs_fetch('cs_tasks', $id);
if (!$t) return ['ok' => false, 'msg' => 'Tarea no encontrada.', 'type' => 'error'];

$pdo->prepare('DELETE FROM cs_tasks WHERE id = ?')->execute([$id]);
cs_audit('tareas', $id, 'eliminar', null, $t['title'], null);

return ['ok' => true, 'msg' => 'Tarea «' . $t['title'] . '» eliminada definitivamente.'];
