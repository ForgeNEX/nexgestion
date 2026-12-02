<?php
require_once __DIR__ . '/_guard.php';
$guard = gestion_taller_action_bootstrap(__FILE__, ['gtot_orden.editar', 'gt_orden.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/settings.php';
require_once __DIR__ . '/../lib/compras.php';

$orderId = (int) ($_POST['work_order_id'] ?? 0);
$partId = (int) ($_POST['part_id'] ?? 0);

if ($orderId <= 0 || $partId <= 0) {
    return ['ok' => false, 'error' => 'Pieza u orden inválida.'];
}

gtalm_prepare($pdo);
gt_workshop_ensure_supplier_orders_schema($pdo); // DDL fuera de la transacción (en MySQL hace commit implícito)
$currentUserId = isset($current_user_id) ? (int) $current_user_id : 0;

try {
    $pdo->beginTransaction();
    $exists = $pdo->prepare('SELECT id FROM mod_gt_parts_used WHERE id = ? AND work_order_id = ? LIMIT 1');
    $exists->execute([$partId, $orderId]);
    if (!$exists->fetchColumn()) {
        $pdo->rollBack();
        return ['ok' => false, 'error' => 'No se encontró la pieza a eliminar.'];
    }
    // Pieza que está en un pedido de compra: si el pedido aún es borrador se quita la
    // línea; si ya se envió (o se recibió) no se borra, para no dejar la línea huérfana.
    $gtcmpPedido = gtcmp_pedidos_de_piezas($pdo, [$partId])[$partId] ?? null;
    $gtcmpAviso = '';
    if ($gtcmpPedido !== null) {
        if ($gtcmpPedido['status'] !== 'draft') {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Está en el pedido ' . $gtcmpPedido['public_code'] . ' (' . mb_strtolower(gtcmp_estado($gtcmpPedido['status'])[0]) . '): cancélala en Compras o devuélvela al proveedor antes de quitarla de la orden.'];
        }
        $pdo->prepare('DELETE FROM mod_gt_supplier_order_items WHERE id = ? AND supplier_order_id = ?')->execute([$gtcmpPedido['item_id'], $gtcmpPedido['id']]);
        gtcmp_recalcular_total($pdo, $gtcmpPedido['id']);
        $gtcmpAviso = ' También se ha quitado del pedido en borrador ' . $gtcmpPedido['public_code'] . '.';
    }
    // Una pieza montada que se borra vuelve al almacén ERP.
    gtalm_sync_part($pdo, $partId, $currentUserId, true);
    $stmt = $pdo->prepare('DELETE FROM mod_gt_parts_used WHERE id = ? AND work_order_id = ?');
    $stmt->execute([$partId, $orderId]);
    $pdo->commit();
    return ['ok' => true, 'message' => 'Pieza eliminada.' . $gtcmpAviso];
} catch (GtStockException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    return ['ok' => false, 'error' => $e->getMessage()];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('delete_part gestion_taller: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar la pieza.'];
}
