<?php
/** prov_delete · Elimina un proveedor y sus tarifas (+historial). Se BLOQUEA si
 *  tiene pedidos o facturas: el rastro económico no se destruye (desactívalo). */

require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_proveedores.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id   = (int)($_POST['id'] ?? 0);
$prov = $id > 0 ? go_fetch('go_proveedores', $id) : null;
if (!$prov) return ['ok' => false, 'msg' => 'Proveedor no encontrado.', 'type' => 'error'];

$st = $pdo->prepare('SELECT COUNT(*) FROM go_pedidos WHERE proveedor_id = ?');
$st->execute([$id]);
$nPed = (int)$st->fetchColumn();
$st = $pdo->prepare("SELECT COUNT(*) FROM go_facturas WHERE direccion='recibida' AND proveedor_id = ?");
$st->execute([$id]);
$nFac = (int)$st->fetchColumn();
if ($nPed > 0 || $nFac > 0) {
    return ['ok' => false, 'msg' => "No se puede eliminar: tiene $nPed pedido(s) y $nFac factura(s). Márcalo inactivo.", 'type' => 'error'];
}

try {
    $pdo->prepare('DELETE FROM go_tarifa_historial WHERE tarifa_id IN (SELECT id FROM go_tarifas WHERE proveedor_id = ?)')->execute([$id]);
    $pdo->prepare('DELETE FROM go_tarifas WHERE proveedor_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM go_proveedores WHERE id = ?')->execute([$id]);
    go_audit('compras', 'go_proveedores', $id, 'eliminar', 'nombre', $prov['nombre'], null);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Proveedor eliminado junto a sus tarifas.', 'type' => 'success'];
