<?php
/** ped_linea_delete · Elimina una línea del pedido (solo borrador/enviado) y
 *  recalcula el importe del pedido. */

require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_pedido_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id    = (int)($_POST['id'] ?? 0);
$linea = $id > 0 ? hue_fetch('hue_pedido_lineas', $id) : null;
if (!$linea) return ['ok' => false, 'msg' => 'Línea no encontrada.', 'type' => 'error'];

$pedId = (int)$linea['pedido_id'];
$ped   = hue_fetch('hue_pedidos', $pedId);
if (!$ped) return ['ok' => false, 'msg' => 'Pedido no encontrado.', 'type' => 'error'];
if (!in_array($ped['estado'], ['borrador', 'enviado'], true)) {
    return ['ok' => false, 'msg' => 'Las líneas no se editan con el pedido ' . $ped['estado'] . '.', 'type' => 'error'];
}

try {
    $pdo->prepare('DELETE FROM hue_pedido_lineas WHERE id = ?')->execute([$id]);
    $pdo->prepare('UPDATE hue_pedidos SET importe = (SELECT COALESCE(SUM(importe),0) FROM hue_pedido_lineas WHERE pedido_id = ?) WHERE id = ?')
        ->execute([$pedId, $pedId]);
    hue_audit('compras', 'hue_pedido_lineas', $id, 'eliminar', 'descripcion', $linea['descripcion'], null);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Línea eliminada; importe recalculado.', 'type' => 'success'];
