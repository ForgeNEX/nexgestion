<?php
/**
 * CORECONS · Cambio de estado de una incidencia de POSTVENTA. resuelta/cerrada
 * fijan fecha_resolucion (reabrir la limpia). Registra la acción en el
 * historial auditable. Para el cierre con notificación al cliente usa pv_cerrar.
 */
require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_postventa.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id     = (int)($_POST['id'] ?? 0);
$estado = (string)($_POST['estado'] ?? '');
$in     = $id > 0 ? go_fetch('go_incidencias', $id) : null;
if (!$in || $in['ambito'] !== 'postventa') return ['ok' => false, 'msg' => 'La incidencia de postventa no existe.', 'type' => 'error'];
if (!isset(go_estados_incidencia()[$estado])) return ['ok' => false, 'msg' => 'Estado no válido.', 'type' => 'error'];
if ($estado === $in['estado']) return ['ok' => true, 'msg' => 'La incidencia ya estaba en ese estado.', 'type' => 'success'];

$resolucion = in_array($estado, ['resuelta', 'cerrada'], true) ? ($in['fecha_resolucion'] ?: date('Y-m-d')) : null;

try {
    $pdo->prepare('UPDATE go_incidencias SET estado = ?, fecha_resolucion = ? WHERE id = ?')->execute([$estado, $resolucion, $id]);
    $pdo->prepare('INSERT INTO go_incidencia_acciones (incidencia_id, accion, user_id) VALUES (?,?,?)')
        ->execute([$id, 'Estado: ' . (go_estados_incidencia()[$in['estado']]['label'] ?? $in['estado']) . ' → ' . go_estados_incidencia()[$estado]['label'], go_current_user_id() ?: 1]);
    go_audit('postventa', 'go_incidencias', $id, 'cambiar_estado', 'estado', $in['estado'], $estado);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al cambiar el estado: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Incidencia ' . $in['numero'] . ' → ' . go_estados_incidencia()[$estado]['label'] . '.', 'type' => 'success'];
