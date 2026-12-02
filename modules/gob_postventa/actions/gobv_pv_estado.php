<?php
/**
 * NEX Obras · gob_postventa · Cambio de estado de una incidencia de POSTVENTA. resuelta/cerrada
 * fijan fecha_resolucion (reabrir la limpia). Registra la acción en el
 * historial auditable. Para el cierre con notificación al cliente usa gobv_pv_cerrar.
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_postventa_action_bootstrap(__FILE__, ['gobv_postventa.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id     = (int)($_POST['id'] ?? 0);
$estado = (string)($_POST['estado'] ?? '');
$in     = $id > 0 ? gob_fetch('gob_incidencias', $id) : null;
if (!$in || $in['ambito'] !== 'postventa') return ['ok' => false, 'msg' => 'La incidencia de postventa no existe.', 'type' => 'error'];
if (!isset(gobo_estados_incidencia()[$estado])) return ['ok' => false, 'msg' => 'Estado no válido.', 'type' => 'error'];
if ($estado === $in['estado']) return ['ok' => true, 'msg' => 'La incidencia ya estaba en ese estado.', 'type' => 'success'];

$resolucion = in_array($estado, ['resuelta', 'cerrada'], true) ? ($in['fecha_resolucion'] ?: date('Y-m-d')) : null;

try {
    $pdo->prepare('UPDATE gob_incidencias SET estado = ?, fecha_resolucion = ? WHERE id = ?')->execute([$estado, $resolucion, $id]);
    $pdo->prepare('INSERT INTO gob_incidencia_acciones (incidencia_id, accion, user_id) VALUES (?,?,?)')
        ->execute([$id, 'Estado: ' . (gobo_estados_incidencia()[$in['estado']]['label'] ?? $in['estado']) . ' → ' . gobo_estados_incidencia()[$estado]['label'], gob_current_user_id() ?: 1]);
    gob_audit('postventa', 'gob_incidencias', $id, 'cambiar_estado', 'estado', $in['estado'], $estado);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al cambiar el estado: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Incidencia ' . $in['numero'] . ' → ' . gobo_estados_incidencia()[$estado]['label'] . '.', 'type' => 'success'];
