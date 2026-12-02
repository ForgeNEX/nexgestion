<?php
/** Grupo Huerta · Cambio rápido de estado de tarea (pendiente|en_curso|completada). */
require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_proyecto_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id     = (int)($_POST['id'] ?? 0);
$estado = (string)($_POST['estado'] ?? '');
$t      = $id > 0 ? hue_fetch('hue_tareas', $id) : null;
if (!$t) return ['ok' => false, 'msg' => 'La tarea no existe.', 'type' => 'error'];
if (!isset(hue_estados_tarea()[$estado])) return ['ok' => false, 'msg' => 'Estado no válido.', 'type' => 'error'];

try {
    $pdo->prepare('UPDATE hue_tareas SET estado = ? WHERE id = ?')->execute([$estado, $id]);
    hue_audit('obras', 'hue_tareas', $id, 'cambiar_estado', 'estado', $t['estado'], $estado);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al cambiar el estado: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Tarea «' . $t['titulo'] . '» → ' . hue_estados_tarea()[$estado]['label'] . '.', 'type' => 'success'];
