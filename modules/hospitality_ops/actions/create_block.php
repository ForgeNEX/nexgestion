<?php
require_once __DIR__ . '/_guard.php';
$guard = hospitality_ops_action_bootstrap(__FILE__, ['hospitality_ops_bloqueos.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';
hos_bootstrap($pdo);

$propertyId = hos_primary_property_id($pdo);
$unitId = (int) ($_POST['unit_id'] ?? 0);
$blockType = (string) ($_POST['block_type'] ?? 'maintenance');
$title = trim((string) ($_POST['title'] ?? ''));
$reason = trim((string) ($_POST['reason'] ?? ''));
$startDate = trim((string) ($_POST['start_date'] ?? ''));
$endDate = trim((string) ($_POST['end_date'] ?? ''));

if ($propertyId <= 0 || $unitId <= 0 || $title === '' || $startDate === '' || $endDate === '') {
    return ['ok' => false, 'error' => 'Alojamiento, habitación, título y fechas son obligatorios.'];
}
if (!hos_parse_date($startDate) || !hos_parse_date($endDate) || $endDate < $startDate) {
    return ['ok' => false, 'error' => 'La fecha fin no puede ser anterior a la fecha inicio.'];
}
$unit = hos_fetch_property_unit($pdo, $propertyId, $unitId);
if (!$unit) {
    return ['ok' => false, 'error' => 'La habitación no pertenece a la propiedad o no está activa.'];
}
if (!isset(hos_block_type_options()[$blockType])) {
    $blockType = 'maintenance';
}
if (hos_has_block_overlap($pdo, $unitId, $startDate, $endDate)) {
    return ['ok' => false, 'error' => 'Ya existe un bloqueo activo en ese rango.'];
}
if (hos_has_reservation_overlap($pdo, $unitId, $startDate, date('Y-m-d', strtotime($endDate . ' +1 day')))) {
    return ['ok' => false, 'error' => 'Existe una estancia activa que colisiona con ese bloqueo.'];
}

try {
    $stmt = $pdo->prepare("
        INSERT INTO res_maintenance_blocks (property_id, unit_id, block_type, title, reason, start_date, end_date, status)
        VALUES (?, ?, ?, ?, ?, ?, ?, 'active')
    ");
    $stmt->execute([$propertyId, $unitId, $blockType, $title, $reason, $startDate, $endDate]);
    return ['ok' => true, 'message' => 'Bloqueo creado correctamente.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo crear el bloqueo.'];
}
