<?php
require_once __DIR__ . '/_guard.php';
$guard = erp_logistica_compras_action_bootstrap(__FILE__, ['erp_log_compras_pedidos.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../lib.php';
erp_purchases_ensure_schema($pdo);

$orderId = (int) ($_POST['order_id'] ?? 0);
$status = trim((string) ($_POST['status'] ?? 'draft'));

try {
    erp_purchases_update_order_status($pdo, $orderId, $status);
    return ['ok' => true, 'message' => 'Estado del pedido actualizado.'];
} catch (Throwable $e) {
    error_log('ERP compras update_purchase_order_status: ' . $e->getMessage());
    return ['ok' => false, 'error' => $e instanceof RuntimeException || $e instanceof InvalidArgumentException ? $e->getMessage() : 'No se pudo actualizar el pedido.'];
}
