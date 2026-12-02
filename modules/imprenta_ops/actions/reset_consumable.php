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
$mcId = (int) ($_POST['mc_id'] ?? 0);

if ($machineId <= 0 || $mcId <= 0) {
    $module_action_result = ['ok' => false, 'error' => 'Datos inválidos.'];
    return;
}

try {
    $stmt = $pdo->prepare('UPDATE mod_print_machine_consumables SET current_usage = 0 WHERE id = ? AND machine_id = ?');
    $stmt->execute([$mcId, $machineId]);
    $module_action_result = ['ok' => true, 'message' => 'Contador reseteado con éxito.'];
} catch (Throwable $e) {
    $module_action_result = ['ok' => false, 'error' => 'Error al resetear: ' . $e->getMessage()];
}
