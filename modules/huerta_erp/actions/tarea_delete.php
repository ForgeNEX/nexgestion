<?php
/** Grupo Huerta · Eliminar tarea de obra (hue_tareas). */
require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_proyecto_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id = (int)($_POST['id'] ?? 0);
$t  = $id > 0 ? hue_fetch('hue_tareas', $id) : null;
if (!$t) return ['ok' => false, 'msg' => 'La tarea no existe.', 'type' => 'error'];

try {
    $pdo->prepare('DELETE FROM hue_tareas WHERE id = ?')->execute([$id]);
    hue_audit('obras', 'hue_tareas', $id, 'eliminar', 'titulo', $t['titulo'], null);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al eliminar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Tarea «' . $t['titulo'] . '» eliminada.', 'type' => 'success'];
