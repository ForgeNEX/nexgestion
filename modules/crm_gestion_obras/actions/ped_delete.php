<?php
/** ped_delete · Elimina un pedido y sus líneas. SOLO en borrador/enviado:
 *  un pedido recibido/facturado ya trazó coste real y no se destruye. */

require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_pedidos.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id  = (int)($_POST['id'] ?? 0);
$ped = $id > 0 ? go_fetch('go_pedidos', $id) : null;
if (!$ped) return ['ok' => false, 'msg' => 'Pedido no encontrado.', 'type' => 'error'];
if (!in_array($ped['estado'], ['borrador', 'enviado'], true)) {
    return ['ok' => false, 'msg' => 'No se puede eliminar un pedido ' . $ped['estado'] . ' (trazabilidad de costes).', 'type' => 'error'];
}

try {
    $pdo->prepare('DELETE FROM go_pedido_lineas WHERE pedido_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM go_pedidos WHERE id = ?')->execute([$id]);
    go_audit('compras', 'go_pedidos', $id, 'eliminar', 'numero', $ped['numero'], null);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Pedido ' . $ped['numero'] . ' eliminado.', 'type' => 'success'];
