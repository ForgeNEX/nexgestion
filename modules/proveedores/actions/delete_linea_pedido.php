<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_pedidos.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/pedidos_helper.php';

$lineaId  = (int)($_POST['linea_id'] ?? 0);
$pedidoId = (int)($_POST['pedido_id'] ?? 0);
if ($lineaId <= 0 || $pedidoId <= 0) return ['ok' => false, 'error' => 'ID no válido.'];
try {
    // La línea debe pertenecer al pedido indicado y el pedido estar en borrador
    // (tras enviar, las líneas sostienen la recepción y el stock recibido).
    $st = $pdo->prepare('SELECT pe.estado FROM prov_pedido_lineas pl JOIN prov_pedidos pe ON pe.id = pl.pedido_id WHERE pl.id = ? AND pl.pedido_id = ?');
    $st->execute([$lineaId, $pedidoId]);
    $estado = $st->fetchColumn();
    if ($estado === false) return ['ok' => false, 'error' => 'Línea no encontrada en este pedido.'];
    if ($estado !== 'borrador') return ['ok' => false, 'error' => 'Solo se pueden eliminar líneas de pedidos en estado borrador.'];

    $pdo->prepare('DELETE FROM prov_pedido_lineas WHERE id=? AND pedido_id=?')->execute([$lineaId, $pedidoId]);
    prov_pedido_recalcular_total($pdo, $pedidoId);
    return ['ok' => true, 'message' => 'Línea eliminada.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al eliminar la línea.'];
}
