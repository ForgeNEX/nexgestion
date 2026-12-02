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
$inkId = (int) ($_POST['ink_id'] ?? 0);
$consumptionRate = (float) ($_POST['consumption_rate'] ?? 0);

if ($machineId <= 0 || $inkId <= 0 || $consumptionRate < 0) {
    $module_action_result = ['ok' => false, 'error' => 'Datos inválidos. Verifica la tasa de consumo.'];
    return;
}

try {
    $stmt = $pdo->prepare('INSERT INTO mod_print_machine_inks (machine_id, ink_id, consumption_rate) VALUES (?, ?, ?)');
    $stmt->execute([$machineId, $inkId, $consumptionRate]);
    $module_action_result = ['ok' => true, 'message' => 'Tinta asignada con éxito.'];
} catch (Throwable $e) {
    $module_action_result = ['ok' => false, 'error' => 'Error al asignar tinta: ' . $e->getMessage()];
}
