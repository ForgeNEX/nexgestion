<?php
require_once __DIR__ . '/_guard.php';
$guard = energia_action_bootstrap(__FILE__, ['energia_liquidaciones.aprobar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/_common.php';
if (!energia_db_has_tables($pdo)) {
    return ['ok' => false, 'error' => 'El modulo no esta instalado.'];
}
$id = (int) ($_POST['liquidacion_id'] ?? 0);
if ($id <= 0) {
    return ['ok' => false, 'error' => 'Liquidacion invalida.'];
}
try {
    $actorId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    $runtimeSnapshot = energia_liquidacion_runtime_snapshot($pdo, $id);
    $preflight = (array) ($runtimeSnapshot['preflight'] ?? []);
    $executionSummary = (array) ($runtimeSnapshot['execution_summary'] ?? []);
    $stmt = $pdo->prepare('UPDATE mod_energia_liquidaciones SET estado = "aprobada" WHERE id = ? AND estado = "cerrada"');
    $stmt->execute([$id]);
    if ($stmt->rowCount() < 1) {
        energia_log_liquidacion_execution($pdo, [
            'liquidacion_id' => $id,
            'action_code' => 'approve_liquidacion',
            'result_status' => 'error',
            'actor_user_id' => $actorId,
            'logic_version' => (string) ($preflight['metadata']['logic_version'] ?? energia_liquidacion_logic_version()),
            'preflight_snapshot' => $preflight,
            'summary_snapshot' => $executionSummary,
            'notes' => 'Solo se puede aprobar una liquidacion cerrada.',
        ]);
        return ['ok' => false, 'error' => 'Solo se puede aprobar una liquidacion cerrada.'];
    }
    energia_log_liquidacion_execution($pdo, [
        'liquidacion_id' => $id,
        'action_code' => 'approve_liquidacion',
        'result_status' => 'ok',
        'actor_user_id' => $actorId,
        'logic_version' => (string) ($preflight['metadata']['logic_version'] ?? energia_liquidacion_logic_version()),
        'preflight_snapshot' => $preflight,
        'summary_snapshot' => $executionSummary,
        'notes' => 'Liquidacion aprobada.',
    ]);
    return ['ok' => true, 'message' => 'Liquidacion aprobada.'];
} catch (Throwable $e) {
    energia_log_liquidacion_execution($pdo, [
        'liquidacion_id' => $id,
        'action_code' => 'approve_liquidacion',
        'result_status' => 'error',
        'actor_user_id' => isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null,
        'logic_version' => energia_liquidacion_logic_version(),
        'preflight_snapshot' => isset($preflight) && is_array($preflight) ? $preflight : [],
        'summary_snapshot' => isset($executionSummary) && is_array($executionSummary) ? $executionSummary : [],
        'notes' => 'No se pudo aprobar la liquidacion: ' . $e->getMessage(),
    ]);
    error_log('[energia] approve_liquidacion: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo aprobar la liquidacion.'];
}
