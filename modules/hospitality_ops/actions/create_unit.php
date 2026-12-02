<?php
require_once __DIR__ . '/_guard.php';
$guard = hospitality_ops_action_bootstrap(__FILE__, ['hospitality_ops_habitaciones.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';
hos_bootstrap($pdo);

$propertyId = hos_primary_property_id($pdo);
$unitTypeId = !empty($_POST['unit_type_id']) ? (int) $_POST['unit_type_id'] : null;
$unitCode = trim((string) ($_POST['unit_code'] ?? ''));
$name = trim((string) ($_POST['name'] ?? ''));
$capacityMax = max(1, min(50, (int) ($_POST['capacity_max'] ?? 1)));
$capacityBase = $capacityMax;
$bedCount = max(0, min(20, (int) ($_POST['bed_count'] ?? 1)));
$hasAirConditioning = !empty($_POST['has_air_conditioning']) ? 1 : 0;
$hasTv = !empty($_POST['has_tv']) ? 1 : 0;
$hasHeating = !empty($_POST['has_heating']) ? 1 : 0;
$hasColdWater = !empty($_POST['has_cold_water']) ? 1 : 0;
$hasHotWater = !empty($_POST['has_hot_water']) ? 1 : 0;
$isActive = array_key_exists('is_active', $_POST) ? (!empty($_POST['is_active']) ? 1 : 0) : 1;

if ($propertyId <= 0 || $unitCode === '' || $name === '') {
    return ['ok' => false, 'error' => 'Alojamiento, código y nombre de habitación son obligatorios.'];
}
try {
    $stmt = $pdo->prepare("
        INSERT INTO res_units (property_id, unit_type_id, unit_code, name, capacity_base, capacity_max, bed_count, has_air_conditioning, has_tv, has_heating, has_cold_water, has_hot_water, status, access_mode, is_active)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'available', 'physical_key', ?)
    ");
    $stmt->execute([$propertyId, $unitTypeId, $unitCode, $name, $capacityBase, $capacityMax, $bedCount, $hasAirConditioning, $hasTv, $hasHeating, $hasColdWater, $hasHotWater, $isActive]);
    hos_redirect_after_non_htmx_success('admin.php?view=hospitality_ops_habitaciones');
    return ['ok' => true, 'message' => 'Unidad creada correctamente.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo crear la unidad.'];
}
