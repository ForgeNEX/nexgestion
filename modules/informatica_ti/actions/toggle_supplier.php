<?php
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
$guard = informatica_ti_action_bootstrap(__FILE__, ['it_proveedores.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/inventory_ops.php';

$id = (int) ($_POST['id'] ?? 0);
if ($id <= 0) {
    return ['ok' => false, 'error' => 'Proveedor inválido.'];
}

try {
    it_inventory_ensure_schema($pdo);

    // No es borrado: un proveedor puede estar referenciado desde activos ya
    // guardados (mod_it_assets.supplier_id) y borrarlo dejaria esa columna
    // huerfana. Se desactiva -deja de ofrecerse en los selects- y se puede
    // reactivar sin perder historico.
    $stmt = $pdo->prepare('UPDATE mod_it_suppliers SET is_active = 1 - is_active, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
    $stmt->execute([':id' => $id]);
    if ($stmt->rowCount() === 0) {
        return ['ok' => false, 'error' => 'Proveedor no encontrado.'];
    }
    return ['ok' => true, 'message' => 'Estado del proveedor actualizado.'];
} catch (Throwable $e) {
    error_log('Error it toggle_supplier: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo cambiar el estado del proveedor.'];
}
