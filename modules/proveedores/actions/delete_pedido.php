<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_pedidos.eliminar'], ['POST']);
if (!$guard['ok']) return $guard;
$id = (int)($_POST['pedido_id'] ?? 0);
if ($id <= 0) return ['ok' => false, 'error' => 'ID no válido.'];
try {
    $st = $pdo->prepare('SELECT estado FROM prov_pedidos WHERE id = ?');
    $st->execute([$id]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row) return ['ok' => false, 'error' => 'Pedido no encontrado.'];
    if ($row['estado'] !== 'borrador') return ['ok' => false, 'error' => 'Solo se pueden eliminar pedidos en estado borrador.'];
    $pdo->prepare('DELETE FROM prov_pedidos WHERE id = ?')->execute([$id]);
    return ['ok' => true, 'message' => 'Pedido eliminado.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al eliminar el pedido.'];
}
