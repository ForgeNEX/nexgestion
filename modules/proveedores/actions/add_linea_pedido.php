<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_pedidos.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/pedidos_helper.php';

$pedidoId = (int)($_POST['pedido_id'] ?? 0);
$prodId   = (int)($_POST['producto_id'] ?? 0);
$descLib  = trim($_POST['descripcion_libre'] ?? '');
$qty      = max(0, (float)str_replace(',', '.', (string)($_POST['cantidad'] ?? 1)));
$pu       = max(0, (float)str_replace(',', '.', (string)($_POST['precio_unitario'] ?? 0)));
$desc     = max(0, min(100, (float)str_replace(',', '.', (string)($_POST['descuento'] ?? 0))));
$sub      = round($qty * $pu * (1 - $desc / 100), 2);

if ($pedidoId <= 0) return ['ok' => false, 'error' => 'ID de pedido no válido.'];
if ($prodId <= 0 && $descLib === '') return ['ok' => false, 'error' => 'Selecciona un producto o escribe una descripción.'];
if ($qty <= 0) return ['ok' => false, 'error' => 'La cantidad debe ser mayor que 0.'];

try {
    $st = $pdo->prepare('SELECT estado FROM prov_pedidos WHERE id = ?');
    $st->execute([$pedidoId]);
    $estado = $st->fetchColumn();
    if ($estado === false) return ['ok' => false, 'error' => 'Pedido no encontrado.'];
    if ($estado !== 'borrador') return ['ok' => false, 'error' => 'Solo se pueden añadir líneas a pedidos en estado borrador.'];

    $pdo->prepare('INSERT INTO prov_pedido_lineas (pedido_id, producto_id, descripcion_libre, cantidad, precio_unitario, descuento_porcentaje, subtotal, cantidad_recibida) VALUES (?,?,?,?,?,?,?,0)')
        ->execute([$pedidoId, $prodId > 0 ? $prodId : null, $descLib !== '' ? $descLib : null, $qty, $pu, $desc, $sub]);
    prov_pedido_recalcular_total($pdo, $pedidoId);
    return ['ok' => true, 'message' => 'Línea añadida.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al añadir la línea.'];
}
