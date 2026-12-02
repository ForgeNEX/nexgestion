<?php

require_once __DIR__ . '/_guard.php';
$bootstrap = imprenta_ops_action_bootstrap(__FILE__, ['imprenta_ops_materiales.editar'], ['POST']);
if (!($bootstrap['ok'] ?? false)) {
    return $bootstrap;
}

$name = trim((string) ($_POST['name'] ?? ''));
$materialType = trim((string) ($_POST['material_type'] ?? 'paper'));
$sku = trim((string) ($_POST['sku'] ?? ''));
$unitCode = trim((string) ($_POST['unit_code'] ?? 'sheet'));
$stockQty = max(0, (float) ($_POST['stock_qty'] ?? 0));
$minStockQty = max(0, (float) ($_POST['min_stock_qty'] ?? 0));
$costUnit = max(0, (float) ($_POST['cost_unit'] ?? 0));
$width = is_numeric($_POST['width_mm'] ?? null) ? (float) $_POST['width_mm'] : null;
$height = is_numeric($_POST['height_mm'] ?? null) ? (float) $_POST['height_mm'] : null;
$gsm = is_numeric($_POST['gsm'] ?? null) ? (float) $_POST['gsm'] : null;

if ($name === '') {
    return ['ok' => false, 'error' => 'El material necesita un nombre.'];
}

$allowedTypes = ['paper', 'ink', 'support', 'packaging', 'other'];
if (!in_array($materialType, $allowedTypes, true)) {
    $materialType = 'paper';
}

$allowedUnits = ['sheet', 'resma', 'millar', 'kg', 'litro', 'metro'];
if (!in_array($unitCode, $allowedUnits, true)) {
    $unitCode = 'sheet';
}

global $pdo;

try {
    $stmt = $pdo->prepare('INSERT INTO mod_print_materials (name, material_type, sku, unit_code, stock_qty, min_stock_qty, cost_unit, width_mm, height_mm, gsm) VALUES (?,?,?,?,?,?,?,?,?,?)');
    $stmt->execute([
        mb_substr($name, 0, 190),
        $materialType,
        $sku !== '' ? mb_substr($sku, 0, 80) : null,
        $unitCode,
        $stockQty,
        $minStockQty,
        $costUnit,
        $width,
        $height,
        $gsm,
    ]);
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo guardar el material.'];
}

return ['ok' => true, 'message' => 'Material guardado.'];
