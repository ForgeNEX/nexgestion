<?php
/** pre_capitulo_delete · Elimina un capítulo y sus partidas; recalcula el presupuesto. */

require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_presupuesto_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id  = (int)($_POST['id'] ?? 0);
$cap = $id > 0 ? go_fetch('go_presupuesto_capitulos', $id) : null;
if (!$cap) return ['ok' => false, 'msg' => 'Capítulo no encontrado.', 'type' => 'error'];

$preId = (int)$cap['presupuesto_id'];
try {
    $pdo->prepare('DELETE FROM go_presupuesto_partidas WHERE capitulo_id=?')->execute([$id]);
    $pdo->prepare('DELETE FROM go_presupuesto_capitulos WHERE id=?')->execute([$id]);
    go_recalc_presupuesto($pdo, $preId);
    go_audit('presupuestos', 'go_presupuesto_capitulos', $id, 'eliminar', null, $cap['nombre']);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Capítulo eliminado.', 'type' => 'success'];
