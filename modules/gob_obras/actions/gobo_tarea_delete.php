<?php
/** NEX Obras · gob_obras · Eliminar tarea de obra (gob_tareas). */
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
$t  = $id > 0 ? gob_fetch('gob_tareas', $id) : null;
if (!$t) return ['ok' => false, 'msg' => 'La tarea no existe.', 'type' => 'error'];

try {
    $pdo->prepare('DELETE FROM gob_tareas WHERE id = ?')->execute([$id]);
    gob_audit('obras', 'gob_tareas', $id, 'eliminar', 'titulo', $t['titulo'], null);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al eliminar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Tarea «' . $t['titulo'] . '» eliminada.', 'type' => 'success'];
