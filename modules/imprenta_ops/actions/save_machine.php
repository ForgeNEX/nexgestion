<?php

require_once __DIR__ . '/_guard.php';
$bootstrap = imprenta_ops_action_bootstrap(__FILE__, ['imprenta_ops_maquinas.editar'], ['POST']);
if (!($bootstrap['ok'] ?? false)) {
    return $bootstrap;
}

$name = trim((string) ($_POST['name'] ?? ''));
$machineType = trim((string) ($_POST['machine_type'] ?? 'digital_sheet'));
$status = trim((string) ($_POST['status'] ?? 'active'));
$maxWidth = is_numeric($_POST['max_width_mm'] ?? null) ? (float) $_POST['max_width_mm'] : null;
$maxHeight = is_numeric($_POST['max_height_mm'] ?? null) ? (float) $_POST['max_height_mm'] : null;
$costHour = max(0, (float) ($_POST['cost_hour'] ?? 0));
$setupCost = max(0, (float) ($_POST['setup_cost'] ?? 0));
$speed = max(0, (float) ($_POST['speed_units_hour'] ?? 0));
$maintenanceThreshold = max(0, (int) ($_POST['maintenance_counter_threshold'] ?? 0));

if ($name === '') {
    return ['ok' => false, 'error' => 'La máquina necesita un nombre.'];
}

$allowedTypes = ['digital_sheet', 'offset', 'large_format', 'cutting', 'finishing'];
if (!in_array($machineType, $allowedTypes, true)) {
    $machineType = 'digital_sheet';
}

$allowedStatuses = ['active', 'inactive', 'maintenance'];
if (!in_array($status, $allowedStatuses, true)) {
    $status = 'active';
}

global $pdo;

try {
    $stmt = $pdo->prepare('INSERT INTO mod_print_machines (name, machine_type, status, max_width_mm, max_height_mm, cost_hour, setup_cost, speed_units_hour, maintenance_counter_threshold) VALUES (?,?,?,?,?,?,?,?,?)');
    $stmt->execute([
        mb_substr($name, 0, 190),
        $machineType,
        $status,
        $maxWidth,
        $maxHeight,
        $costHour,
        $setupCost,
        $speed,
        $maintenanceThreshold,
    ]);
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo guardar la máquina.'];
}

return ['ok' => true, 'message' => 'Máquina guardada.'];
