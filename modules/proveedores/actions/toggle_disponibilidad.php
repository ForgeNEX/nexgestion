<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_perfil.editar', 'proveedores_productos.editar'], ['POST']);
if (!$guard['ok']) return $guard;
$ppId  = (int)($_POST['pp_id'] ?? 0);
$disp  = trim($_POST['disponibilidad'] ?? '');
if ($ppId <= 0) return ['ok' => false, 'error' => 'ID no válido.'];
if (!in_array($disp, ['disponible','no_disponible','descatalogado'], true)) return ['ok' => false, 'error' => 'Disponibilidad no válida.'];
try {
    $st = $pdo->prepare('UPDATE prov_proveedor_producto SET disponibilidad = ? WHERE id = ?');
    $st->execute([$disp, $ppId]);
    return ['ok' => true, 'message' => 'Disponibilidad actualizada.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al actualizar disponibilidad.'];
}
