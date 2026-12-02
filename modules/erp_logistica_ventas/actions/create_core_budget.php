<?php
/**
 * Crea el presupuesto desde Finanzas core; ERP solo inicia el puente.
 */
require_once __DIR__ . '/_guard.php';

$guard = erp_logistica_ventas_action_bootstrap(__FILE__, ['erp_log_ventas_pedidos.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';
require_once __DIR__ . '/../../../src/Modulos/GestorModulos.php';

$orderId = max(0, (int) ($_POST['order_id'] ?? 0));
$currentUserId = max(0, (int) ($GLOBALS['current_user_id'] ?? ($_SESSION['user_id'] ?? 0)));
$currentGroupId = isset($GLOBALS['current_group_id']) ? (int) $GLOBALS['current_group_id'] : null;

if ($orderId <= 0) {
    return ['ok' => false, 'error' => 'Debes indicar el pedido que se quiere presupuestar.'];
}

try {
    $rootPath = realpath(__DIR__ . '/../../../');
    $gestor = new \App\Modulos\GestorModulos($pdo, $rootPath ?: dirname(__DIR__, 3));
    if (!$gestor->tienePermiso('crm_core', 'propuestas_presupuestos.crear', $currentGroupId)) {
        return ['ok' => false, 'error' => 'Tu grupo puede gestionar pedidos, pero no crear presupuestos en Finanzas.'];
    }

    $result = erp_sales_create_core_budget($pdo, $orderId, $currentUserId);
    $link = is_array($result['link'] ?? null) ? $result['link'] : [];
    $budgetId = (int) ($link['document_id'] ?? 0);

    return [
        'ok' => true,
        'message' => !empty($result['created'])
            ? 'Presupuesto borrador creado en Finanzas.'
            : 'Este pedido ya estaba vinculado al presupuesto #' . $budgetId . '.',
    ];
} catch (Throwable $e) {
    error_log('ERP ventas create_core_budget: ' . $e->getMessage());
    return ['ok' => false, 'error' => $e instanceof RuntimeException || $e instanceof InvalidArgumentException ? $e->getMessage() : 'No se pudo crear el presupuesto en Finanzas.'];
}
