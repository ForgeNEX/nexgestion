<?php

require_once __DIR__ . '/_guard.php';
$bootstrap = imprenta_ops_action_bootstrap(__FILE__, ['imprenta_ops_tintas.editar'], ['POST']);
if (!($bootstrap['ok'] ?? false)) {
    return $bootstrap;
}

$name = trim((string) ($_POST['name'] ?? ''));
$colorHex = trim((string) ($_POST['color_hex'] ?? ''));
$stockQty = max(0, (float) ($_POST['stock_qty'] ?? 0));
$minStockQty = max(0, (float) ($_POST['min_stock_qty'] ?? 0));
$costUnit = max(0, (float) ($_POST['cost_unit'] ?? 0));
$unitCode = trim((string) ($_POST['unit_code'] ?? 'ml'));

if ($name === '') {
    return ['ok' => false, 'error' => 'La tinta necesita un nombre.'];
}

global $pdo;

try {
    $stmt = $pdo->prepare('INSERT INTO mod_print_inks (name, color_hex, stock_qty, min_stock_qty, cost_unit, unit_code) VALUES (?,?,?,?,?,?)');
    $stmt->execute([
        mb_substr($name, 0, 190),
        mb_substr($colorHex, 0, 20),
        $stockQty,
        $minStockQty,
        $costUnit,
        mb_substr($unitCode, 0, 20),
    ]);
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo guardar la tinta.'];
}

return ['ok' => true, 'message' => 'Tinta guardada.'];
