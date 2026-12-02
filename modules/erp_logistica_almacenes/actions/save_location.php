<?php
require_once __DIR__ . '/_guard.php';
$guard = erp_logistica_almacenes_action_bootstrap(__FILE__, ['erp_log_alm_ubicaciones.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';

erp_warehouse_ensure_schema($pdo);

$warehouseId = (int) ($_POST['warehouse_id'] ?? 0);
$code = trim((string) ($_POST['code'] ?? ''));
$name = trim((string) ($_POST['name'] ?? ''));
$zoneLabel = trim((string) ($_POST['zone_label'] ?? ''));
$notes = trim((string) ($_POST['notes'] ?? ''));

try {
    erp_warehouse_create_location($pdo, $warehouseId, $code, $name, $zoneLabel, $notes);
    return ['ok' => true, 'message' => 'Ubicación creada correctamente.'];
} catch (Throwable $e) {
    error_log('ERP almacenes save_location: ' . $e->getMessage());
    return ['ok' => false, 'error' => $e->getMessage() ?: 'No se pudo crear la ubicación.'];
}
