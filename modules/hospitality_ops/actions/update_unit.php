<?php
require_once __DIR__ . '/_guard.php';
$guard = hospitality_ops_action_bootstrap(__FILE__, ['hospitality_ops_habitaciones.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';
hos_bootstrap($pdo);

$id = (int) ($_POST['id'] ?? 0);
$propertyId = hos_primary_property_id($pdo);
$unitTypeId = !empty($_POST['unit_type_id']) ? (int) $_POST['unit_type_id'] : null;
$unitCode = trim((string) ($_POST['unit_code'] ?? ''));
$name = trim((string) ($_POST['name'] ?? ''));
$capacityMax = max(1, min(50, (int) ($_POST['capacity_max'] ?? 1)));
$bedCount = max(0, min(20, (int) ($_POST['bed_count'] ?? 1)));
$hasAirConditioning = !empty($_POST['has_air_conditioning']) ? 1 : 0;
$hasTv = !empty($_POST['has_tv']) ? 1 : 0;
$hasHeating = !empty($_POST['has_heating']) ? 1 : 0;
$hasColdWater = !empty($_POST['has_cold_water']) ? 1 : 0;
$hasHotWater = !empty($_POST['has_hot_water']) ? 1 : 0;
$isActive = !empty($_POST['is_active']) ? 1 : 0;

if ($id <= 0 || $propertyId <= 0 || $unitCode === '' || $name === '') {
    return ['ok' => false, 'error' => 'Datos insuficientes para actualizar la unidad.'];
}
$property = hos_primary_property($pdo);
if (!$property || (int) ($property['is_active'] ?? 0) !== 1) {
    return ['ok' => false, 'error' => 'La propiedad indicada no existe o está inactiva.'];
}
$currentUnit = hos_fetch_unit($pdo, $id);
if (!$currentUnit) {
    return ['ok' => false, 'error' => 'La habitación indicada no existe.'];
}
$capacityBase = $capacityMax;
$status = (string) ($currentUnit['status'] ?? 'available');
$accessMode = (string) ($currentUnit['access_mode'] ?? 'physical_key');
if ((int) ($currentUnit['property_id'] ?? 0) !== $propertyId && (hos_reservation_has_active_stay($pdo, $id) || hos_table_exists($pdo, 'res_access_devices'))) {
    $deviceStmt = $pdo->prepare('SELECT id FROM res_access_devices WHERE unit_id = ? LIMIT 1');
    $deviceStmt->execute([$id]);
    if ($deviceStmt->fetchColumn()) {
        return ['ok' => false, 'error' => 'No se puede mover una habitación con dispositivos o reservas operativas asociadas.'];
    }
}

try {
    $stmt = $pdo->prepare("
        UPDATE res_units
        SET property_id = ?, unit_type_id = ?, unit_code = ?, name = ?, capacity_base = ?, capacity_max = ?, bed_count = ?, has_air_conditioning = ?, has_tv = ?, has_heating = ?, has_cold_water = ?, has_hot_water = ?, status = ?, access_mode = ?, is_active = ?, updated_at = CURRENT_TIMESTAMP
        WHERE id = ?
    ");
    $stmt->execute([$propertyId, $unitTypeId, $unitCode, $name, $capacityBase, $capacityMax, $bedCount, $hasAirConditioning, $hasTv, $hasHeating, $hasColdWater, $hasHotWater, $status, $accessMode, $isActive, $id]);
    hos_redirect_after_non_htmx_success('admin.php?view=hospitality_ops_habitaciones');
    return ['ok' => true, 'message' => 'Unidad actualizada correctamente.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo actualizar la unidad.'];
}
