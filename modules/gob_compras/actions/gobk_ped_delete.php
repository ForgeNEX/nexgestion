<?php
/** ped_delete · Elimina un pedido y sus líneas. SOLO en borrador/enviado:
 *  un pedido recibido/facturado ya trazó coste real y no se destruye. */

require_once __DIR__ . '/_guard.php';
$__guard = gob_compras_action_bootstrap(__FILE__, ['gobk_pedidos.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id  = (int)($_POST['id'] ?? 0);
$ped = $id > 0 ? gob_fetch('gob_pedidos', $id) : null;
if (!$ped) return ['ok' => false, 'msg' => 'Pedido no encontrado.', 'type' => 'error'];
if (!in_array($ped['estado'], ['borrador', 'enviado'], true)) {
    return ['ok' => false, 'msg' => 'No se puede eliminar un pedido ' . $ped['estado'] . ' (trazabilidad de costes).', 'type' => 'error'];
}

try {
    $pdo->prepare('DELETE FROM gob_pedido_lineas WHERE pedido_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM gob_pedidos WHERE id = ?')->execute([$id]);
    gob_audit('compras', 'gob_pedidos', $id, 'eliminar', 'numero', $ped['numero'], null);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Pedido ' . $ped['numero'] . ' eliminado.', 'type' => 'success'];
