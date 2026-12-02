<?php

require_once __DIR__ . '/_guard.php';
$bootstrap = imprenta_ops_action_bootstrap(__FILE__, ['imprenta_ops_operaciones.editar'], ['POST']);
if (!($bootstrap['ok'] ?? false)) {
    return $bootstrap;
}

$name = trim((string) ($_POST['name'] ?? ''));
$phase = trim((string) ($_POST['phase'] ?? 'postpress'));
$pricingMode = trim((string) ($_POST['pricing_mode'] ?? 'manual'));
$unitCode = trim((string) ($_POST['unit_code'] ?? 'unit'));
$costUnit = max(0, (float) ($_POST['cost_unit'] ?? 0));
$setupCost = max(0, (float) ($_POST['setup_cost'] ?? 0));
$minCost = max(0, (float) ($_POST['min_cost'] ?? 0));

if ($name === '') {
    return ['ok' => false, 'error' => 'La operación necesita un nombre.'];
}

global $pdo;

try {
    $stmt = $pdo->prepare('INSERT INTO mod_print_operations (name, phase, pricing_mode, unit_code, cost_unit, setup_cost, min_cost) VALUES (?,?,?,?,?,?,?)');
    $stmt->execute([
        mb_substr($name, 0, 190),
        mb_substr($phase, 0, 80),
        mb_substr($pricingMode, 0, 40),
        mb_substr($unitCode, 0, 20),
        $costUnit,
        $setupCost,
        $minCost,
    ]);
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo guardar la operación.'];
}

return ['ok' => true, 'message' => 'Operación guardada.'];
