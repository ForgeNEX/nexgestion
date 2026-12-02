<?php
require_once __DIR__ . '/_guard.php';
$guard = erp_logistica_ventas_action_bootstrap(__FILE__, ['erp_log_dashboard.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';

erp_sales_ensure_schema($pdo);

$currentUserId = (int) ($_SESSION['user_id'] ?? 0);

try {
    $pdo->beginTransaction();
    $result = erp_sales_run_integrity_audit($pdo, $currentUserId);
    $pdo->commit();

    $message = 'Control ERP ejecutado. ';
    $message .= (int) ($result['lines_repaired'] ?? 0) . ' ajustes de línea, ';
    $message .= (int) ($result['orders_released'] ?? 0) . ' pedidos liberados, ';
    $message .= (int) ($result['orders_progressed'] ?? 0) . ' pedidos avanzados.';

    return ['ok' => true, 'message' => $message];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('ERP ventas run_integrity_audit: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo ejecutar el control de integridad ERP.'];
}
