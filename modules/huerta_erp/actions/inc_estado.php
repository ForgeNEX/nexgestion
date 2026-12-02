<?php
/**
 * Grupo Huerta · Cambio de estado de incidencia de obra. resuelta/cerrada fijan
 * fecha_resolucion (reabrir la limpia). Registra la acción en el historial.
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

$id     = (int)($_POST['id'] ?? 0);
$estado = (string)($_POST['estado'] ?? '');
$in     = $id > 0 ? hue_fetch('hue_incidencias', $id) : null;
if (!$in) return ['ok' => false, 'msg' => 'La incidencia no existe.', 'type' => 'error'];
if (!isset(hue_estados_incidencia()[$estado])) return ['ok' => false, 'msg' => 'Estado no válido.', 'type' => 'error'];
if ($estado === $in['estado']) return ['ok' => true, 'msg' => 'La incidencia ya estaba en ese estado.', 'type' => 'success'];

$resolucion = in_array($estado, ['resuelta', 'cerrada'], true) ? ($in['fecha_resolucion'] ?: date('Y-m-d')) : null;

try {
    $pdo->prepare('UPDATE hue_incidencias SET estado = ?, fecha_resolucion = ? WHERE id = ?')->execute([$estado, $resolucion, $id]);
    $pdo->prepare('INSERT INTO hue_incidencia_acciones (incidencia_id, accion, user_id) VALUES (?,?,?)')
        ->execute([$id, 'Estado: ' . (hue_estados_incidencia()[$in['estado']]['label'] ?? $in['estado']) . ' → ' . hue_estados_incidencia()[$estado]['label'], hue_current_user_id() ?: 1]);
    hue_audit('obras', 'hue_incidencias', $id, 'cambiar_estado', 'estado', $in['estado'], $estado);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al cambiar el estado: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Incidencia ' . $in['numero'] . ' → ' . hue_estados_incidencia()[$estado]['label'] . '.', 'type' => 'success'];
