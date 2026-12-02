<?php
/**
 * Actualiza datos editables del pedido (fechas y notas).
 * El estado NUNCA se cambia desde aquí: usar update_pedido_estado (transiciones
 * validadas) o el flujo de recepción (registrar_recepcion).
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/_guard.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_pedidos.editar'], ['POST']);
if (!$guard['ok']) return $guard;
$id      = (int)($_POST['pedido_id'] ?? 0);
$fecha   = trim($_POST['fecha_pedido'] ?? '');
$entrega = trim($_POST['fecha_entrega_prevista'] ?? '');
$notas   = trim($_POST['notas'] ?? '');

if ($id <= 0) return ['ok' => false, 'error' => 'ID no válido.'];
if ($fecha !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}/', $fecha)) $fecha = '';
if ($entrega !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}/', $entrega)) $entrega = '';

try {
    $st = $pdo->prepare('SELECT estado, fecha_pedido FROM prov_pedidos WHERE id = ?');
    $st->execute([$id]);
    $ped = $st->fetch(PDO::FETCH_ASSOC);
    if (!$ped) return ['ok' => false, 'error' => 'Pedido no encontrado.'];

    // La cabecera solo es editable en borrador; después el pedido ya está
    // comprometido con el proveedor (usar estado/recepción/factura para el resto).
    if ($ped['estado'] !== 'borrador') {
        return ['ok' => false, 'error' => 'Solo se puede editar la cabecera de un pedido en estado borrador.'];
    }

    $pdo->prepare('UPDATE prov_pedidos SET fecha_pedido=?, fecha_entrega_prevista=?, notas=?, updated_at=? WHERE id=?')
        ->execute([$fecha !== '' ? $fecha : $ped['fecha_pedido'], $entrega !== '' ? $entrega : null,
                   $notas !== '' ? $notas : null, date('Y-m-d H:i:s'), $id]);
    return ['ok' => true, 'message' => 'Pedido actualizado.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al actualizar el pedido.'];
}
