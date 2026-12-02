<?php
require_once __DIR__ . '/_guard.php';
$guard = erp_logistica_ventas_action_bootstrap(__FILE__, ['erp_log_ventas_fidelizacion.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';

erp_sales_ensure_schema($pdo);

$clientId = (int) ($_POST['client_id'] ?? 0);
$pointsDelta = (int) ($_POST['points_delta'] ?? 0);
$movementType = trim((string) ($_POST['movement_type'] ?? 'adjustment'));
$notes = trim((string) ($_POST['notes'] ?? ''));
$currentUserId = (int) ($_SESSION['user_id'] ?? 0);

if ($clientId <= 0 || $pointsDelta === 0) {
    return ['ok' => false, 'error' => 'Cliente y ajuste de puntos son obligatorios.'];
}

try {
    $pdo->beginTransaction();
    erp_sales_adjust_loyalty($pdo, $clientId, $pointsDelta, $movementType, $notes, $currentUserId);
    $pdo->commit();
    return ['ok' => true, 'message' => 'Saldo de fidelización actualizado.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('ERP ventas save_loyalty: ' . $e->getMessage());
    return ['ok' => false, 'error' => $e->getMessage() ?: 'No se pudo guardar el movimiento de fidelización.'];
}
