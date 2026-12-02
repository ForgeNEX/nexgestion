<?php
require_once __DIR__ . '/_guard.php';
$guard = energia_action_bootstrap(__FILE__, ['energia_liquidaciones.pagar'], ['POST']);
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
    $pdo->beginTransaction();
    $actorId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    $runtimeSnapshot = energia_liquidacion_runtime_snapshot($pdo, $id);
    $preflight = (array) ($runtimeSnapshot['preflight'] ?? []);
    $executionSummary = (array) ($runtimeSnapshot['execution_summary'] ?? []);
    $stmt = $pdo->prepare('UPDATE mod_energia_liquidaciones SET estado = "pagada" WHERE id = ? AND estado = "aprobada"');
    $stmt->execute([$id]);
    if ($stmt->rowCount() < 1) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        energia_log_liquidacion_execution($pdo, [
            'liquidacion_id' => $id,
            'action_code' => 'pay_liquidacion',
            'result_status' => 'error',
            'actor_user_id' => $actorId,
            'logic_version' => (string) ($preflight['metadata']['logic_version'] ?? energia_liquidacion_logic_version()),
            'preflight_snapshot' => $preflight,
            'summary_snapshot' => $executionSummary,
            'notes' => 'Solo se puede marcar como pagada una liquidacion aprobada.',
        ]);
        return ['ok' => false, 'error' => 'Solo se puede marcar como pagada una liquidacion aprobada.'];
    }
    if (energia_table_has_column($pdo, 'mod_energia_liquidacion_items', 'recovery_status')) {
        $affectedRecoveries = [];
        $selRecovery = $pdo->prepare('SELECT id, contrato_id FROM mod_energia_liquidacion_items WHERE liquidacion_id = ? AND tipo_linea = "recuperacion" AND (recovery_status IS NULL OR recovery_status = "pendiente")');
        $selRecovery->execute([$id]);
        $affectedRecoveries = $selRecovery->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $recoveryStmt = $pdo->prepare('UPDATE mod_energia_liquidacion_items SET recovery_status = "aplicada", recovery_resolved_at = CURRENT_TIMESTAMP WHERE liquidacion_id = ? AND tipo_linea = "recuperacion" AND (recovery_status IS NULL OR recovery_status = "pendiente")');
        $recoveryStmt->execute([$id]);
        foreach ($affectedRecoveries as $recovery) {
            energia_event($pdo, (int) ($recovery['contrato_id'] ?? 0), 'recovery_aplicada_liquidacion', 'Recovery aplicada al pagar la liquidacion #' . $id, $actorId, [
                'item_id' => (int) ($recovery['id'] ?? 0),
                'liquidacion_id' => $id,
                'recovery_status' => 'aplicada',
            ]);
        }
    }
    $pdo->commit();
    energia_log_liquidacion_execution($pdo, [
        'liquidacion_id' => $id,
        'action_code' => 'pay_liquidacion',
        'result_status' => 'ok',
        'actor_user_id' => $actorId,
        'logic_version' => (string) ($preflight['metadata']['logic_version'] ?? energia_liquidacion_logic_version()),
        'preflight_snapshot' => $preflight,
        'summary_snapshot' => $executionSummary,
        'notes' => 'Liquidacion marcada como pagada.',
    ]);
    return ['ok' => true, 'message' => 'Liquidacion marcada como pagada.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    energia_log_liquidacion_execution($pdo, [
        'liquidacion_id' => $id,
        'action_code' => 'pay_liquidacion',
        'result_status' => 'error',
        'actor_user_id' => isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null,
        'logic_version' => energia_liquidacion_logic_version(),
        'preflight_snapshot' => isset($preflight) && is_array($preflight) ? $preflight : [],
        'summary_snapshot' => isset($executionSummary) && is_array($executionSummary) ? $executionSummary : [],
        'notes' => 'No se pudo marcar como pagada: ' . $e->getMessage(),
    ]);
    error_log('[energia] pay_liquidacion: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo marcar como pagada.'];
}
