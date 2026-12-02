<?php
require_once __DIR__ . '/_guard.php';

$guard = erp_logistica_compras_action_bootstrap(__FILE__, ['erp_log_compras_facturas_proveedor.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../lib.php';

try {
    $groupId = max(0, (int) ($GLOBALS['current_group_id'] ?? 0));
    $userId = max(0, (int) ($GLOBALS['current_user_id'] ?? 0));
    $basePath = realpath(__DIR__ . '/../../../') ?: dirname(__DIR__, 3);
    $modules = new \App\Modulos\GestorModulos($pdo, $basePath);
    if (!$modules->tienePermiso('crm_core', 'gastos.crear', $groupId)) {
        throw new RuntimeException('Necesitas el permiso Gastos · Crear para registrar una factura de proveedor.');
    }
    $pdo->beginTransaction();
    $result = erp_purchases_create_supplier_invoice($pdo, $_POST, $groupId, $userId);
    $pdo->commit();
    return ['ok' => true, 'message' => 'Factura de proveedor registrada y gasto #' . (int) $result['core_expense_id'] . ' creado en Finanzas.'];
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('ERP compras register_supplier_invoice: ' . $exception->getMessage());
    return ['ok' => false, 'error' => $exception instanceof RuntimeException || $exception instanceof InvalidArgumentException
        ? $exception->getMessage()
        : 'No se pudo registrar la factura de proveedor.'];
}
