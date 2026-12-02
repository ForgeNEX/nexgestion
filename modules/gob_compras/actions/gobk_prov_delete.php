<?php
/** prov_delete · Elimina un proveedor y sus tarifas (+historial). Se BLOQUEA si
 *  tiene pedidos o facturas: el rastro económico no se destruye (desactívalo). */

require_once __DIR__ . '/_guard.php';
$__guard = gob_compras_action_bootstrap(__FILE__, ['gobk_proveedores.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id   = (int)($_POST['id'] ?? 0);
$prov = $id > 0 ? gob_fetch('gob_proveedores', $id) : null;
if (!$prov) return ['ok' => false, 'msg' => 'Proveedor no encontrado.', 'type' => 'error'];

$st = $pdo->prepare('SELECT COUNT(*) FROM gob_pedidos WHERE proveedor_id = ?');
$st->execute([$id]);
$nPed = (int)$st->fetchColumn();
$nFac = 0;
if (gob_table_exists($pdo, 'gob_facturas')) { // gob_facturas es de gob_finanzas: probe
    try {
        $st = $pdo->prepare("SELECT COUNT(*) FROM gob_facturas WHERE direccion='recibida' AND proveedor_id = ?");
        $st->execute([$id]);
        $nFac = (int)$st->fetchColumn();
    } catch (Throwable $e) { $nFac = 0; }
}
if ($nPed > 0 || $nFac > 0) {
    return ['ok' => false, 'msg' => "No se puede eliminar: tiene $nPed pedido(s) y $nFac factura(s). Márcalo inactivo.", 'type' => 'error'];
}

try {
    $pdo->prepare('DELETE FROM gob_tarifa_historial WHERE tarifa_id IN (SELECT id FROM gob_tarifas WHERE proveedor_id = ?)')->execute([$id]);
    $pdo->prepare('DELETE FROM gob_tarifas WHERE proveedor_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM gob_proveedores WHERE id = ?')->execute([$id]);
    gob_audit('compras', 'gob_proveedores', $id, 'eliminar', 'nombre', $prov['nombre'], null);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Proveedor eliminado junto a sus tarifas.', 'type' => 'success'];
