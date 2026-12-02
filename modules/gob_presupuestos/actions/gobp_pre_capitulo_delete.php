<?php
/** gobp_pre_capitulo_delete · Elimina un capítulo y sus partidas; recalcula el presupuesto. */

require_once __DIR__ . '/_guard.php';
$__guard = gob_presupuestos_action_bootstrap(__FILE__, ['gobp_presupuesto_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id  = (int)($_POST['id'] ?? 0);
$cap = $id > 0 ? gob_fetch('gob_presupuesto_capitulos', $id) : null;
if (!$cap) return ['ok' => false, 'msg' => 'Capítulo no encontrado.', 'type' => 'error'];

$preId = (int)$cap['presupuesto_id'];
try {
    $pdo->prepare('DELETE FROM gob_presupuesto_partidas WHERE capitulo_id=?')->execute([$id]);
    $pdo->prepare('DELETE FROM gob_presupuesto_capitulos WHERE id=?')->execute([$id]);
    gobp_recalc_presupuesto($pdo, $preId);
    gob_audit('presupuestos', 'gob_presupuesto_capitulos', $id, 'eliminar', null, $cap['nombre']);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Capítulo eliminado.', 'type' => 'success'];
