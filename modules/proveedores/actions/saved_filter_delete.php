<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
// Filtros guardados se usan desde varias listas (Panel, Productos, Pedidos);
// basta con poder ver cualquiera de ellas.
$guard = proveedores_action_bootstrap(__FILE__, [
    'proveedores_panel.ver',
    'proveedores_productos.ver',
    'proveedores_pedidos.ver',
], ['POST']);
if (!$guard['ok']) return $guard;

$id     = (int)($_POST['filter_id'] ?? 0);
$userId = (int)($GLOBALS['current_user_id'] ?? ($_SESSION['user_id'] ?? 0));
if ($id <= 0) return ['ok' => false, 'error' => 'ID no válido.'];
try {
    $pdo->prepare('DELETE FROM prov_saved_filters WHERE id = ? AND user_id = ?')->execute([$id, $userId]);
    return ['ok' => true, 'message' => 'Filtro eliminado.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al eliminar el filtro.'];
}
