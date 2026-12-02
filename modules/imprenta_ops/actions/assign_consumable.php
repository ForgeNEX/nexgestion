<?php
/** @var PDO $pdo */

require_once __DIR__ . '/_guard.php';
$bootstrap = imprenta_ops_action_bootstrap(__FILE__, ['imprenta_ops_maquina_detalle.editar'], ['POST']);
if (!($bootstrap['ok'] ?? false)) {
    return $bootstrap;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    return;
}

$machineId = (int) ($_POST['machine_id'] ?? 0);
$consumableId = (int) ($_POST['consumable_id'] ?? 0);
$lifespan = (int) ($_POST['expected_lifespan'] ?? 0);
$usage = (int) ($_POST['current_usage'] ?? 0);

if ($machineId <= 0 || $consumableId <= 0 || $lifespan <= 0) {
    $module_action_result = ['ok' => false, 'error' => 'Datos inválidos. Verifica vida útil.'];
    return;
}

try {
    $stmt = $pdo->prepare('INSERT INTO mod_print_machine_consumables (machine_id, consumable_id, expected_lifespan, current_usage) VALUES (?, ?, ?, ?)');
    $stmt->execute([$machineId, $consumableId, $lifespan, $usage]);
    $module_action_result = ['ok' => true, 'message' => 'Consumible asignado con éxito.'];
} catch (Throwable $e) {
    $module_action_result = ['ok' => false, 'error' => 'Error al asignar consumible: ' . $e->getMessage()];
}
