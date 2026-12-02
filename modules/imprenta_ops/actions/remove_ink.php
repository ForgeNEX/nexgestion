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
$miId = (int) ($_POST['mi_id'] ?? 0);

if ($machineId <= 0 || $miId <= 0) {
    $module_action_result = ['ok' => false, 'error' => 'Datos inválidos.'];
    return;
}

try {
    $stmt = $pdo->prepare('DELETE FROM mod_print_machine_inks WHERE id = ? AND machine_id = ?');
    $stmt->execute([$miId, $machineId]);
    $module_action_result = ['ok' => true, 'message' => 'Tinta desvinculada con éxito.'];
} catch (Throwable $e) {
    $module_action_result = ['ok' => false, 'error' => 'Error al desvincular tinta: ' . $e->getMessage()];
}
