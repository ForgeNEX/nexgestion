<?php
/** gobp_pre_partida_delete · Elimina una partida y recalcula el presupuesto. */

require_once __DIR__ . '/_guard.php';
$__guard = gob_presupuestos_action_bootstrap(__FILE__, ['gobp_presupuesto_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id = (int)($_POST['id'] ?? 0);
$p  = $id > 0 ? gob_fetch('gob_presupuesto_partidas', $id) : null;
if (!$p) return ['ok' => false, 'msg' => 'Partida no encontrada.', 'type' => 'error'];

$preId = (int)$p['presupuesto_id'];
try {
    $pdo->prepare('DELETE FROM gob_presupuesto_partidas WHERE id=?')->execute([$id]);
    gobp_recalc_presupuesto($pdo, $preId);
    gob_audit('presupuestos', 'gob_presupuesto_partidas', $id, 'eliminar', null, $p['descripcion']);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Partida eliminada.', 'type' => 'success'];
