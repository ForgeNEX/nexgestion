<?php
/**
 * gobf_tes_delete · Elimina un movimiento de tesorería. Los movimientos REALIZADOS
 * ligados a una factura no se eliminan desde aquí (son rastro del pago/cobro:
 * gestiónalos desde la propia factura). Devuelve flash array.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_finanzas_action_bootstrap(__FILE__, ['gobf_tesoreria.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id  = (int)($_POST['id'] ?? 0);
$mov = $id > 0 ? gob_fetch('gob_tesoreria', $id) : null;
if (!$mov) return ['ok' => false, 'msg' => 'Movimiento no encontrado.', 'type' => 'error'];
if ($mov['estado'] === 'realizado' && !empty($mov['factura_id'])) {
    return ['ok' => false, 'msg' => 'Este movimiento es el rastro del pago/cobro de una factura: gestiónalo desde la factura.', 'type' => 'error'];
}

try {
    $pdo->prepare('DELETE FROM gob_tesoreria WHERE id=?')->execute([$id]);
    gob_audit('finanzas', 'gob_tesoreria', $id, 'eliminar', 'concepto', $mov['concepto'], null);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al eliminar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Movimiento «' . $mov['concepto'] . '» eliminado.', 'type' => 'success'];
