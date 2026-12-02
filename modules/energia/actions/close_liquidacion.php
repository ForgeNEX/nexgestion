<?php
require_once __DIR__ . '/_guard.php';
$guard = energia_action_bootstrap(__FILE__, ['energia_liquidaciones.cerrar'], ['POST']);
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
    if (!$preflight['ok']) {
        $parts = [];
        $coverageIssues = (int) ($preflight['counts']['comerciales_sin_cobertura'] ?? 0);
        $integrityIssues = (int) ($preflight['counts']['integridad_bloqueos'] ?? 0);
        if ($coverageIssues > 0) {
            $parts[] = $coverageIssues . ' comerciales sin cobertura en la jerarquia de la liquidacion';
        }
        if ($integrityIssues > 0) {
            $parts[] = $integrityIssues . ' bloqueos de integridad economica';
        }
        $message = 'Preflight bloqueado: ' . ($parts !== [] ? implode(' · ', $parts) : 'revisa la liquidacion antes de cerrarla.');
        energia_log_liquidacion_execution($pdo, [
            'liquidacion_id' => $id,
            'action_code' => 'close_liquidacion',
            'result_status' => 'blocked',
            'actor_user_id' => $actorId,
            'logic_version' => (string) ($preflight['metadata']['logic_version'] ?? energia_liquidacion_logic_version()),
            'preflight_snapshot' => $preflight,
            'summary_snapshot' => $executionSummary,
            'notes' => $message,
        ]);
        return [
            'ok' => false,
            'error' => $message,
        ];
    }
    $stmt = $pdo->prepare('UPDATE mod_energia_liquidaciones SET estado = "cerrada" WHERE id = ? AND estado = "borrador"');
    $stmt->execute([$id]);
    if ($stmt->rowCount() < 1) {
        energia_log_liquidacion_execution($pdo, [
            'liquidacion_id' => $id,
            'action_code' => 'close_liquidacion',
            'result_status' => 'error',
            'actor_user_id' => $actorId,
            'logic_version' => (string) ($preflight['metadata']['logic_version'] ?? energia_liquidacion_logic_version()),
            'preflight_snapshot' => $preflight,
            'summary_snapshot' => $executionSummary,
            'notes' => 'Solo se puede cerrar una liquidacion en borrador.',
        ]);
        return ['ok' => false, 'error' => 'Solo se puede cerrar una liquidacion en borrador.'];
    }
    energia_log_liquidacion_execution($pdo, [
        'liquidacion_id' => $id,
        'action_code' => 'close_liquidacion',
        'result_status' => 'ok',
        'actor_user_id' => $actorId,
        'logic_version' => (string) ($preflight['metadata']['logic_version'] ?? energia_liquidacion_logic_version()),
        'preflight_snapshot' => $preflight,
        'summary_snapshot' => $executionSummary,
        'notes' => 'Liquidacion cerrada.',
    ]);
    return ['ok' => true, 'message' => 'Liquidacion cerrada.'];
} catch (Throwable $e) {
    energia_log_liquidacion_execution($pdo, [
        'liquidacion_id' => $id,
        'action_code' => 'close_liquidacion',
        'result_status' => 'error',
        'actor_user_id' => isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null,
        'logic_version' => energia_liquidacion_logic_version(),
        'preflight_snapshot' => isset($preflight) && is_array($preflight) ? $preflight : [],
        'summary_snapshot' => isset($executionSummary) && is_array($executionSummary) ? $executionSummary : [],
        'notes' => 'No se pudo cerrar la liquidacion: ' . $e->getMessage(),
    ]);
    error_log('[energia] close_liquidacion: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo cerrar la liquidacion.'];
}
