<?php
/**
 * CORECONS · Eliminación de una incidencia de POSTVENTA y su historial de
 * acciones (go_incidencia_acciones). Solo ámbito 'postventa'.
 */
require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_postventa.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id = (int)($_POST['id'] ?? 0);
$in = $id > 0 ? go_fetch('go_incidencias', $id) : null;
if (!$in || $in['ambito'] !== 'postventa') {
    return ['ok' => false, 'msg' => 'La incidencia de postventa no existe.', 'type' => 'error'];
}

try {
    $pdo->prepare('DELETE FROM go_incidencia_acciones WHERE incidencia_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM go_incidencias WHERE id = ?')->execute([$id]);
    go_audit('postventa', 'go_incidencias', $id, 'eliminar', 'numero', $in['numero'], null);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al eliminar la incidencia: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Incidencia ' . $in['numero'] . ' eliminada con su historial.', 'type' => 'success'];
