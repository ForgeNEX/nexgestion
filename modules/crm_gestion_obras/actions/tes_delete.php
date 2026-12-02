<?php
/**
 * tes_delete · Elimina un movimiento de tesorería. Los movimientos REALIZADOS
 * ligados a una factura no se eliminan desde aquí (son rastro del pago/cobro:
 * gestiónalos desde la propia factura). Devuelve flash array.
 */

require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_tesoreria.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id  = (int)($_POST['id'] ?? 0);
$mov = $id > 0 ? go_fetch('go_tesoreria', $id) : null;
if (!$mov) return ['ok' => false, 'msg' => 'Movimiento no encontrado.', 'type' => 'error'];
if ($mov['estado'] === 'realizado' && !empty($mov['factura_id'])) {
    return ['ok' => false, 'msg' => 'Este movimiento es el rastro del pago/cobro de una factura: gestiónalo desde la factura.', 'type' => 'error'];
}

try {
    $pdo->prepare('DELETE FROM go_tesoreria WHERE id=?')->execute([$id]);
    go_audit('finanzas', 'go_tesoreria', $id, 'eliminar', 'concepto', $mov['concepto'], null);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al eliminar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Movimiento «' . $mov['concepto'] . '» eliminado.', 'type' => 'success'];
