<?php
/**
 * NEX Obras · gob_obras · Eliminar fase/hito del cronograma. Desengancha las dependencias
 * que apuntaban a ella y recalcula el progreso de la obra.
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_obras_action_bootstrap(__FILE__, ['gobo_proyecto_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';

// El core incluye las acciones en su propio ámbito: $pdo NO se hereda, hay que
// tomarlo del global que deja el guard (mismo patrón que las acciones gobc_*).
$pdo = $GLOBALS['pdo'];

$id = (int)($_POST['id'] ?? 0);
$t  = $id > 0 ? gob_fetch('gob_crono_tareas', $id) : null;
if (!$t) return ['ok' => false, 'msg' => 'La fase no existe.', 'type' => 'error'];

try {
    $pdo->prepare('UPDATE gob_crono_tareas SET dependencia_id = NULL WHERE dependencia_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM gob_crono_tareas WHERE id = ?')->execute([$id]);
    gob_audit('obras', 'gob_crono_tareas', $id, 'eliminar', 'nombre', $t['nombre'], null);
    gobo_obra_progreso($pdo, (int)$t['obra_id']);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al eliminar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Fase «' . $t['nombre'] . '» eliminada del cronograma.', 'type' => 'success'];
