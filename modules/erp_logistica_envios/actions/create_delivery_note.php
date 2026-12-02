<?php
/** Genera un albarán logístico operativo; no crea ni modifica documentos fiscales. */

require_once __DIR__ . '/_guard.php';

$guard = erp_logistica_envios_action_bootstrap(__FILE__, ['erp_log_env_albaranes.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../lib.php';

erp_shipping_ensure_schema($pdo);
$shipmentId = (int) ($_POST['shipment_id'] ?? 0);
$currentUserId = (int) ($_SESSION['user_id'] ?? 0);

try {
    $pdo->beginTransaction();
    $deliveryNote = erp_shipping_create_delivery_note($pdo, $shipmentId, $currentUserId);
    $pdo->commit();
    return ['ok' => true, 'message' => 'Albarán ' . (string) $deliveryNote['delivery_note_number'] . ' generado. No es una factura ni tiene efecto fiscal.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('ERP envios create_delivery_note: ' . $e->getMessage());
    return ['ok' => false, 'error' => $e instanceof RuntimeException ? $e->getMessage() : 'No se pudo generar el albarán.'];
}
