<?php
require_once __DIR__ . '/_guard.php';
$guard = erp_logistica_compras_action_bootstrap(__FILE__, ['erp_log_compras_proveedores.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../lib.php';
erp_purchases_ensure_schema($pdo);

try {
    $supplierId = erp_purchases_create_supplier($pdo, $_POST);
    return ['ok' => true, 'message' => $supplierId > 0 ? 'Proveedor guardado correctamente.' : 'No se pudo guardar el proveedor.'];
} catch (Throwable $e) {
    error_log('ERP compras save_supplier: ' . $e->getMessage());
    return ['ok' => false, 'error' => $e instanceof RuntimeException || $e instanceof InvalidArgumentException ? $e->getMessage() : 'No se pudo guardar el proveedor.'];
}
