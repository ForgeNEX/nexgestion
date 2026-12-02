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

    $stmt = $pdo->prepare('SELECT estado FROM mod_energia_liquidaciones WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $estadoActual = (string) ($stmt->fetchColumn() ?: '');
    $nuevoEstado = $estadoActual === 'aprobada' ? 'cerrada' : ($estadoActual === 'cerrada' ? 'borrador' : '');

    if ($nuevoEstado === '') {
        energia_log_liquidacion_execution($pdo, [
            'liquidacion_id' => $id,
            'action_code' => 'reopen_liquidacion',
            'result_status' => 'error',
            'actor_user_id' => $actorId,
            'logic_version' => (string) ($preflight['metadata']['logic_version'] ?? energia_liquidacion_logic_version()),
            'preflight_snapshot' => $preflight,
            'summary_snapshot' => $executionSummary,
            'notes' => 'Solo se pueden reabrir liquidaciones cerradas o aprobadas no pagadas.',
        ]);
        return ['ok' => false, 'error' => 'Solo se pueden reabrir liquidaciones cerradas o aprobadas no pagadas.'];
    }

    $upd = $pdo->prepare('UPDATE mod_energia_liquidaciones SET estado = ? WHERE id = ? AND estado = ?');
    $upd->execute([$nuevoEstado, $id, $estadoActual]);
    if ($upd->rowCount() < 1) {
        energia_log_liquidacion_execution($pdo, [
            'liquidacion_id' => $id,
            'action_code' => 'reopen_liquidacion',
            'result_status' => 'error',
            'actor_user_id' => $actorId,
            'logic_version' => (string) ($preflight['metadata']['logic_version'] ?? energia_liquidacion_logic_version()),
            'preflight_snapshot' => $preflight,
            'summary_snapshot' => $executionSummary,
            'notes' => 'No se pudo cambiar el estado de la liquidacion al reabrir.',
        ]);
        return ['ok' => false, 'error' => 'No se pudo reabrir la liquidacion.'];
    }

    energia_log_liquidacion_execution($pdo, [
        'liquidacion_id' => $id,
        'action_code' => 'reopen_liquidacion',
        'result_status' => 'ok',
        'actor_user_id' => $actorId,
        'logic_version' => (string) ($preflight['metadata']['logic_version'] ?? energia_liquidacion_logic_version()),
        'preflight_snapshot' => $preflight,
        'summary_snapshot' => $executionSummary,
        'notes' => 'Liquidacion reabierta de ' . $estadoActual . ' a ' . $nuevoEstado . '.',
    ]);

    return ['ok' => true, 'message' => 'Liquidacion reabierta a estado ' . $nuevoEstado . '.'];
} catch (Throwable $e) {
    energia_log_liquidacion_execution($pdo, [
        'liquidacion_id' => $id,
        'action_code' => 'reopen_liquidacion',
        'result_status' => 'error',
        'actor_user_id' => isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null,
        'logic_version' => energia_liquidacion_logic_version(),
        'preflight_snapshot' => isset($preflight) && is_array($preflight) ? $preflight : [],
        'summary_snapshot' => isset($executionSummary) && is_array($executionSummary) ? $executionSummary : [],
        'notes' => 'No se pudo reabrir la liquidacion: ' . $e->getMessage(),
    ]);
    error_log('[energia] reopen_liquidacion: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo reabrir la liquidacion.'];
}
