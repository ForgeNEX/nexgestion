<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_panel.eliminar'], ['POST']);
if (!$guard['ok']) return $guard;
$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) return ['ok' => false, 'error' => 'ID no válido.'];

// Verificar dependencias: pedidos no en borrador
try {
    $st = $pdo->prepare('SELECT COUNT(*) FROM prov_pedidos WHERE proveedor_id = ? AND estado != "borrador"');
    $st->execute([$id]);
    if ((int)$st->fetchColumn() > 0) {
        return ['ok' => false, 'error' => 'No se puede eliminar: el proveedor tiene pedidos activos. Cambia su estado a inactivo en su lugar.'];
    }
} catch (Throwable $e) {}

try {
    $st = $pdo->prepare('DELETE FROM prov_proveedores WHERE id = ?');
    $st->execute([$id]);
    return ['ok' => true, 'message' => 'Proveedor eliminado.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al eliminar el proveedor.'];
}
