<?php

require_once __DIR__ . '/_guard.php';
$bootstrap = imprenta_ops_action_bootstrap(__FILE__, ['imprenta_ops_trabajo_detalle.editar'], ['POST']);
if (!($bootstrap['ok'] ?? false)) {
    return $bootstrap;
}

$componentId = max(0, (int) ($_POST['component_id'] ?? 0));
$jobId = max(0, (int) ($_POST['job_id'] ?? 0));

if ($componentId <= 0 || $jobId <= 0) {
    return ['ok' => false, 'error' => 'Petición incompleta.'];
}

global $pdo;

try {
    $stmt = $pdo->prepare('DELETE FROM mod_print_job_components WHERE id = ? AND job_id = ?');
    $stmt->execute([$componentId, $jobId]);
} catch (Throwable $e) {
    $_GET['id'] = $jobId;
    return ['ok' => false, 'error' => 'No se pudo eliminar el componente.'];
}

$_GET['id'] = $jobId;

return ['ok' => true, 'message' => 'Componente eliminado.'];
