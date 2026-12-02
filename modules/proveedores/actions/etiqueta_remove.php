<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_perfil.editar'], ['POST']);
if (!$guard['ok']) return $guard;

$proveedorId = (int)($_POST['proveedor_id'] ?? 0);
$etiquetaId  = (int)($_POST['etiqueta_id'] ?? 0);

if ($proveedorId <= 0 || $etiquetaId <= 0) {
    return ['ok' => false, 'error' => 'Parámetros no válidos.'];
}

try {
    $pdo->prepare('DELETE FROM prov_proveedor_etiquetas WHERE proveedor_id = ? AND etiqueta_id = ?')
        ->execute([$proveedorId, $etiquetaId]);
    return ['ok' => true, 'message' => 'Etiqueta eliminada correctamente.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al eliminar la etiqueta.'];
}
