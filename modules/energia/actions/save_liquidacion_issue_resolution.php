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
if (!energia_table_exists($pdo, 'mod_energia_liquidacion_issue_resolutions')) {
    return ['ok' => false, 'error' => 'La resolución de incidencias no está disponible temporalmente.'];
}
$liquidacionId = (int) ($_POST['liquidacion_id'] ?? 0);
$issueCode = trim((string) ($_POST['issue_code'] ?? ''));
$issueScope = strtolower(trim((string) ($_POST['issue_scope'] ?? 'warning')));
$issueLabel = trim((string) ($_POST['issue_label'] ?? ''));
$status = strtolower(trim((string) ($_POST['resolution_status'] ?? 'pendiente')));
$notes = trim((string) ($_POST['resolution_notes'] ?? ''));
$resolutionContextUrl = trim((string) ($_POST['resolution_context_url'] ?? ''));
$resolutionContextLabel = trim((string) ($_POST['resolution_context_label'] ?? ''));
$resolutionContextFocusType = trim((string) ($_POST['resolution_context_focus_type'] ?? ''));
$resolutionContextFocusValue = trim((string) ($_POST['resolution_context_focus_value'] ?? ''));
$resolutionContextFocusAux = trim((string) ($_POST['resolution_context_focus_aux'] ?? ''));
$resolutionPreviousContextUrl = trim((string) ($_POST['resolution_previous_context_url'] ?? ''));
$resolutionPreviousContextLabel = trim((string) ($_POST['resolution_previous_context_label'] ?? ''));
$resolutionPreviousContextFocusType = trim((string) ($_POST['resolution_previous_context_focus_type'] ?? ''));
$resolutionPreviousContextFocusValue = trim((string) ($_POST['resolution_previous_context_focus_value'] ?? ''));
$resolutionPreviousContextFocusAux = trim((string) ($_POST['resolution_previous_context_focus_aux'] ?? ''));
if ($liquidacionId <= 0 || $issueCode === '' || $issueLabel === '') {
    return ['ok' => false, 'error' => 'Incidencia de liquidacion invalida.'];
}
if (!in_array($issueScope, ['blocking', 'warning'], true)) {
    return ['ok' => false, 'error' => 'Scope de incidencia invalido.'];
}
if (!in_array($status, ['pendiente', 'resuelta', 'asumida'], true)) {
    return ['ok' => false, 'error' => 'Estado de resolucion invalido.'];
}
try {
    $check = $pdo->prepare('SELECT id FROM mod_energia_liquidaciones WHERE id = ? LIMIT 1');
    $check->execute([$liquidacionId]);
    if (!$check->fetchColumn()) {
        return ['ok' => false, 'error' => 'Liquidacion no encontrada.'];
    }
    $actorId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    $runtimeSnapshot = energia_liquidacion_runtime_snapshot($pdo, $liquidacionId);
    $preflight = (array) ($runtimeSnapshot['preflight'] ?? []);
    $executionSummary = (array) ($runtimeSnapshot['execution_summary'] ?? []);
    $statusLabels = [
        'pendiente' => 'pendiente',
        'resuelta' => 'resuelta',
        'asumida' => 'asumida',
    ];
    $statusLabel = (string) ($statusLabels[$status] ?? $status);
    $resolutionSummary = [
        'issue_code' => $issueCode,
        'issue_scope' => $issueScope,
        'issue_label' => $issueLabel,
        'status' => $status,
        'status_label' => $statusLabel,
        'notes' => $notes,
        'context_url' => $resolutionContextUrl,
        'context_label' => $resolutionContextLabel,
        'context_focus_type' => $resolutionContextFocusType,
        'context_focus_value' => $resolutionContextFocusValue,
        'context_focus_aux' => $resolutionContextFocusAux,
        'previous_context_url' => $resolutionPreviousContextUrl,
        'previous_context_label' => $resolutionPreviousContextLabel,
        'previous_context_focus_type' => $resolutionPreviousContextFocusType,
        'previous_context_focus_value' => $resolutionPreviousContextFocusValue,
        'previous_context_focus_aux' => $resolutionPreviousContextFocusAux,
    ];
    $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    if ($driver === 'sqlite') {
        $sql = "
            INSERT INTO mod_energia_liquidacion_issue_resolutions (liquidacion_id, issue_code, issue_scope, issue_label, status, notes, resolved_by, resolved_at, updated_at)
            VALUES (:liquidacion_id, :issue_code, :issue_scope, :issue_label, :status, :notes, :resolved_by, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
            ON CONFLICT(liquidacion_id, issue_code) DO UPDATE SET
                issue_scope = excluded.issue_scope,
                issue_label = excluded.issue_label,
                status = excluded.status,
                notes = excluded.notes,
                resolved_by = excluded.resolved_by,
                resolved_at = CURRENT_TIMESTAMP,
                updated_at = CURRENT_TIMESTAMP
        ";
    } else {
        $sql = "
            INSERT INTO mod_energia_liquidacion_issue_resolutions (liquidacion_id, issue_code, issue_scope, issue_label, status, notes, resolved_by, resolved_at, updated_at)
            VALUES (:liquidacion_id, :issue_code, :issue_scope, :issue_label, :status, :notes, :resolved_by, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
            ON DUPLICATE KEY UPDATE
                issue_scope = VALUES(issue_scope),
                issue_label = VALUES(issue_label),
                status = VALUES(status),
                notes = VALUES(notes),
                resolved_by = VALUES(resolved_by),
                resolved_at = CURRENT_TIMESTAMP,
                updated_at = CURRENT_TIMESTAMP
        ";
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':liquidacion_id' => $liquidacionId,
        ':issue_code' => $issueCode,
        ':issue_scope' => $issueScope,
        ':issue_label' => $issueLabel,
        ':status' => $status,
        ':notes' => $notes !== '' ? $notes : null,
        ':resolved_by' => $actorId > 0 ? $actorId : null,
    ]);

    $logNotes = 'Resolucion de incidencia guardada: ' . $issueLabel . ' [' . $issueCode . '] · estado ' . $statusLabel . '.';
    if ($notes !== '') {
        $logNotes .= ' · ' . $notes;
    }
    energia_log_liquidacion_execution($pdo, [
        'liquidacion_id' => $liquidacionId,
        'action_code' => 'save_liquidacion_issue_resolution',
        'result_status' => 'ok',
        'actor_user_id' => $actorId,
        'logic_version' => (string) ($preflight['metadata']['logic_version'] ?? energia_liquidacion_logic_version()),
        'preflight_snapshot' => $preflight,
        'summary_snapshot' => $executionSummary + ['issue_resolution' => $resolutionSummary],
        'notes' => $logNotes,
    ]);

    return ['ok' => true, 'message' => 'Resolucion de incidencia guardada.'];
} catch (Throwable $e) {
    if ($liquidacionId > 0) {
        energia_log_liquidacion_execution($pdo, [
            'liquidacion_id' => $liquidacionId,
            'action_code' => 'save_liquidacion_issue_resolution',
            'result_status' => 'error',
            'actor_user_id' => isset($actorId) && $actorId > 0 ? $actorId : null,
            'logic_version' => isset($preflight['metadata']['logic_version']) ? (string) $preflight['metadata']['logic_version'] : energia_liquidacion_logic_version(),
            'preflight_snapshot' => isset($preflight) && is_array($preflight) ? $preflight : [],
            'summary_snapshot' => (isset($executionSummary) && is_array($executionSummary) ? $executionSummary : []) + ['issue_resolution' => $resolutionSummary ?? [
                'issue_code' => $issueCode,
                'issue_scope' => $issueScope,
                'issue_label' => $issueLabel,
                'status' => $status,
                'status_label' => isset($statusLabel) ? $statusLabel : $status,
                'notes' => $notes,
            ]],
            'notes' => 'No se pudo guardar la resolucion de incidencia [' . $issueCode . ']: ' . $e->getMessage(),
        ]);
    }
    error_log('[energia] save_liquidacion_issue_resolution: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la resolucion de incidencia.'];
}
