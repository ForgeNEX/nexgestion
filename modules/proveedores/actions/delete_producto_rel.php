<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_perfil.editar', 'proveedores_productos.editar'], ['POST']);
if (!$guard['ok']) return $guard;
$ppId = (int)($_POST['pp_id'] ?? 0);
if ($ppId <= 0) return ['ok' => false, 'error' => 'ID no válido.'];
try {
    $st = $pdo->prepare('DELETE FROM prov_proveedor_producto WHERE id = ?');
    $st->execute([$ppId]);
    return ['ok' => true, 'message' => 'Relación proveedor-producto eliminada.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al eliminar la relación.'];
}
