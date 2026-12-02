<?php
/** NEX Obras · gob_obras · Cambio rápido de estado de tarea (pendiente|en_curso|completada). */
require_once __DIR__ . '/_guard.php';
$__guard = gob_obras_action_bootstrap(__FILE__, ['gobo_proyecto_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';

// El core incluye las acciones en su propio ámbito: $pdo NO se hereda, hay que
// tomarlo del global que deja el guard (mismo patrón que las acciones gobc_*).
$pdo = $GLOBALS['pdo'];

$id     = (int)($_POST['id'] ?? 0);
$estado = (string)($_POST['estado'] ?? '');
$t      = $id > 0 ? gob_fetch('gob_tareas', $id) : null;
if (!$t) return ['ok' => false, 'msg' => 'La tarea no existe.', 'type' => 'error'];
if (!isset(gobo_estados_tarea()[$estado])) return ['ok' => false, 'msg' => 'Estado no válido.', 'type' => 'error'];

try {
    $pdo->prepare('UPDATE gob_tareas SET estado = ? WHERE id = ?')->execute([$estado, $id]);
    gob_audit('obras', 'gob_tareas', $id, 'cambiar_estado', 'estado', $t['estado'], $estado);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al cambiar el estado: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Tarea «' . $t['titulo'] . '» → ' . gobo_estados_tarea()[$estado]['label'] . '.', 'type' => 'success'];
