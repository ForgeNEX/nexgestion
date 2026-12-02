<?php

require_once __DIR__ . '/_guard.php';
$bootstrap = imprenta_ops_action_bootstrap(__FILE__, ['imprenta_ops_trabajo_detalle.editar'], ['POST']);
if (!($bootstrap['ok'] ?? false)) {
    return $bootstrap;
}

$jobId = max(0, (int) ($_POST['job_id'] ?? 0));
$componentId = max(0, (int) ($_POST['component_id'] ?? 0));
if ($jobId <= 0) {
    return ['ok' => false, 'error' => 'Primero debes guardar el trabajo técnico.'];
}

$name = trim((string) ($_POST['name'] ?? ''));
$componentType = trim((string) ($_POST['component_type'] ?? 'print_piece'));
$widthMm = trim((string) ($_POST['width_mm'] ?? ''));
$heightMm = trim((string) ($_POST['height_mm'] ?? ''));
$pages = max(1, (int) ($_POST['pages'] ?? 1));
$colorsSpec = trim((string) ($_POST['colors_spec'] ?? ''));
$materialId = max(0, (int) ($_POST['material_id'] ?? 0));
$machineId = max(0, (int) ($_POST['machine_id'] ?? 0));
$quantity = max(0, (int) ($_POST['quantity'] ?? 0));

if ($name === '') {
    $_GET['id'] = $jobId;
    return ['ok' => false, 'error' => 'El componente necesita un nombre.'];
}

$allowedTypes = ['print_piece', 'cover', 'interior', 'insert', 'finishing'];
if (!in_array($componentType, $allowedTypes, true)) {
    $componentType = 'print_piece';
}

$widthValue = is_numeric($widthMm) ? (float) $widthMm : null;
$heightValue = is_numeric($heightMm) ? (float) $heightMm : null;

global $pdo;

try {
    if ($componentId > 0) {
        $stmt = $pdo->prepare('UPDATE mod_print_job_components SET name = ?, component_type = ?, width_mm = ?, height_mm = ?, pages = ?, colors_spec = ?, material_id = ?, machine_id = ?, quantity = ?, setup_json = NULL WHERE id = ? AND job_id = ?');
        $stmt->execute([
            mb_substr($name, 0, 190),
            $componentType,
            $widthValue,
            $heightValue,
            $pages,
            $colorsSpec !== '' ? mb_substr($colorsSpec, 0, 40) : null,
            $materialId > 0 ? $materialId : null,
            $machineId > 0 ? $machineId : null,
            $quantity,
            $componentId,
            $jobId,
        ]);
    } else {
        $stmt = $pdo->prepare('INSERT INTO mod_print_job_components (job_id, name, component_type, width_mm, height_mm, pages, colors_spec, material_id, machine_id, quantity, setup_json) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
        $stmt->execute([
            $jobId,
            mb_substr($name, 0, 190),
            $componentType,
            $widthValue,
            $heightValue,
            $pages,
            $colorsSpec !== '' ? mb_substr($colorsSpec, 0, 40) : null,
            $materialId > 0 ? $materialId : null,
            $machineId > 0 ? $machineId : null,
            $quantity,
            null,
        ]);
    }
} catch (Throwable $e) {
    $_GET['id'] = $jobId;
    return ['ok' => false, 'error' => 'No se pudo guardar el componente.'];
}

$_GET['id'] = $jobId;

return ['ok' => true, 'message' => $componentId > 0 ? 'Componente actualizado.' : 'Componente añadido.'];
