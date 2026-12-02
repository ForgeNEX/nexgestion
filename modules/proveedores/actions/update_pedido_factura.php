<?php
/**
 * Actualiza la referencia y el estado de factura de un pedido.
 * Acción PROPIA de la página de Pedidos (Proveedores): el Resumen del módulo
 * Inventario solo muestra la factura y enlaza aquí; no la edita.
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/_guard.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_pedidos.editar'], ['POST']);
if (!$guard['ok']) return $guard;

$pedidoId      = (int)($_POST['pedido_id'] ?? 0);
$facturaEstado = trim($_POST['factura_estado'] ?? 'sin_factura');
$facturaRef    = trim($_POST['factura_ref'] ?? '');

$estadosValidos = ['sin_factura', 'factura_pendiente', 'factura_recibida', 'conciliada'];
if ($pedidoId <= 0) return ['ok' => false, 'error' => 'Pedido no válido.'];
if (!in_array($facturaEstado, $estadosValidos, true)) return ['ok' => false, 'error' => 'Estado de factura no válido.'];

try {
    $st = $pdo->prepare('SELECT COUNT(*) FROM prov_pedidos WHERE id = ?');
    $st->execute([$pedidoId]);
    if ((int)$st->fetchColumn() === 0) return ['ok' => false, 'error' => 'Pedido no encontrado.'];

    $pdo->prepare('UPDATE prov_pedidos SET factura_estado = ?, factura_ref = ?, updated_at = ? WHERE id = ?')
        ->execute([$facturaEstado, $facturaRef !== '' ? mb_substr($facturaRef, 0, 100) : null, date('Y-m-d H:i:s'), $pedidoId]);
    return ['ok' => true, 'message' => 'Factura del pedido actualizada.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al actualizar la factura.'];
}
