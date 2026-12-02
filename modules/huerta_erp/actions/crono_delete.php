<?php
/**
 * Grupo Huerta · Eliminar fase/hito del cronograma. Desengancha las dependencias
 * que apuntaban a ella y recalcula el progreso de la obra.
 */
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
$t  = $id > 0 ? hue_fetch('hue_crono_tareas', $id) : null;
if (!$t) return ['ok' => false, 'msg' => 'La fase no existe.', 'type' => 'error'];

try {
    $pdo->prepare('UPDATE hue_crono_tareas SET dependencia_id = NULL WHERE dependencia_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM hue_crono_tareas WHERE id = ?')->execute([$id]);
    hue_audit('obras', 'hue_crono_tareas', $id, 'eliminar', 'nombre', $t['nombre'], null);
    hue_obra_progreso($pdo, (int)$t['obra_id']);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al eliminar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Fase «' . $t['nombre'] . '» eliminada del cronograma.', 'type' => 'success'];
