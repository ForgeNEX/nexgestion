<?php
/** facp_delete · Elimina una factura de proveedor NO pagada. Las pagadas se
 *  bloquean: ya generaron movimiento de tesorería y, en su caso, coste real. */

require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_facturas_proveedor.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id  = (int)($_POST['id'] ?? 0);
$fac = $id > 0 ? hue_fetch('hue_facturas', $id) : null;
if (!$fac || $fac['direccion'] !== 'recibida') return ['ok' => false, 'msg' => 'Factura no encontrada.', 'type' => 'error'];
if ($fac['estado'] === 'pagada') {
    return ['ok' => false, 'msg' => 'No se puede eliminar una factura pagada (tesorería y coste ya registrados).', 'type' => 'error'];
}

try {
    $pdo->prepare('DELETE FROM hue_facturas WHERE id = ?')->execute([$id]);
    hue_audit('compras', 'hue_facturas', $id, 'eliminar', 'numero', $fac['numero'], null);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Factura ' . $fac['numero'] . ' eliminada.', 'type' => 'success'];
