<?php
/** CORECONS · Cambio rápido de estado de tarea (pendiente|en_curso|completada). */
require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_proyecto_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id     = (int)($_POST['id'] ?? 0);
$estado = (string)($_POST['estado'] ?? '');
$t      = $id > 0 ? go_fetch('go_tareas', $id) : null;
if (!$t) return ['ok' => false, 'msg' => 'La tarea no existe.', 'type' => 'error'];
if (!isset(go_estados_tarea()[$estado])) return ['ok' => false, 'msg' => 'Estado no válido.', 'type' => 'error'];

try {
    $pdo->prepare('UPDATE go_tareas SET estado = ? WHERE id = ?')->execute([$estado, $id]);
    go_audit('obras', 'go_tareas', $id, 'cambiar_estado', 'estado', $t['estado'], $estado);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al cambiar el estado: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Tarea «' . $t['titulo'] . '» → ' . go_estados_tarea()[$estado]['label'] . '.', 'type' => 'success'];
