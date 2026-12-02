<?php
require_once __DIR__ . '/_guard.php';
$guard = taller_reparaciones_action_bootstrap(__FILE__, ['tr_config.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/settings.php';

tr_workshop_ensure_providers_schema($pdo);

$supplierId = (int) ($_POST['supplier_id'] ?? 0);
if ($supplierId <= 0) {
    return ['ok' => false, 'error' => 'Proveedor inválido.'];
}

try {
    $rowStmt = $pdo->prepare('SELECT is_active FROM mod_tr_suppliers WHERE id = ? LIMIT 1');
    $rowStmt->execute([$supplierId]);
    $current = $rowStmt->fetchColumn();
    if ($current === false) {
        return ['ok' => false, 'error' => 'Proveedor no encontrado.'];
    }
    $next = (int) $current === 1 ? 0 : 1;
    $up = $pdo->prepare('UPDATE mod_tr_suppliers SET is_active = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    $up->execute([$next, $supplierId]);
    return ['ok' => true, 'message' => $next === 1 ? 'Proveedor reactivado.' : 'Proveedor desactivado.'];
} catch (Throwable $e) {
    error_log('toggle_supplier taller_reparaciones: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo cambiar el estado del proveedor.'];
}
