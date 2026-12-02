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
if (!energia_table_has_column($pdo, 'mod_energia_liquidaciones', 'integrity_review_notes')) {
    return ['ok' => false, 'error' => 'La revisión de integridad no está disponible temporalmente.'];
}
$hasReviewHistory = energia_table_exists($pdo, 'mod_energia_liquidacion_revisiones');
$hasReviewHistorySummary = $hasReviewHistory && energia_table_has_column($pdo, 'mod_energia_liquidacion_revisiones', 'summary_snapshot_json');
$liquidacionId = (int) ($_POST['liquidacion_id'] ?? 0);
$notes = trim((string) ($_POST['integrity_review_notes'] ?? ''));
if ($liquidacionId <= 0) {
    return ['ok' => false, 'error' => 'Liquidacion invalida.'];
}
if ($notes === '') {
    return ['ok' => false, 'error' => 'Indica una nota de revision de integridad.'];
}
try {
    $stmt = $pdo->prepare('SELECT id, periodo, estado, integrity_review_notes FROM mod_energia_liquidaciones WHERE id = ? LIMIT 1');
    $stmt->execute([$liquidacionId]);
    $current = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$current) {
        return ['ok' => false, 'error' => 'Liquidacion no encontrada.'];
    }

    $actorId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    $runtimeSnapshot = energia_liquidacion_runtime_snapshot($pdo, $liquidacionId, $current);
    $preflight = (array) ($runtimeSnapshot['preflight'] ?? energia_liquidacion_preflight($pdo, $liquidacionId));
    $executionSummary = (array) ($runtimeSnapshot['execution_summary'] ?? []);
    $update = $pdo->prepare('UPDATE mod_energia_liquidaciones SET integrity_review_notes = ?, integrity_reviewed_by = ?, integrity_reviewed_at = CURRENT_TIMESTAMP WHERE id = ?');
    $update->execute([$notes, $actorId > 0 ? $actorId : null, $liquidacionId]);
    if ($hasReviewHistory) {
        if ($hasReviewHistorySummary) {
            $insertHistory = $pdo->prepare('INSERT INTO mod_energia_liquidacion_revisiones (liquidacion_id, notes, preflight_snapshot_json, summary_snapshot_json, actor_user_id) VALUES (?, ?, ?, ?, ?)');
            $insertHistory->execute([
                $liquidacionId,
                $notes,
                json_encode($preflight, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                $executionSummary !== [] ? json_encode($executionSummary, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
                $actorId > 0 ? $actorId : null,
            ]);
        } else {
            $insertHistory = $pdo->prepare('INSERT INTO mod_energia_liquidacion_revisiones (liquidacion_id, notes, preflight_snapshot_json, actor_user_id) VALUES (?, ?, ?, ?)');
            $insertHistory->execute([
                $liquidacionId,
                $notes,
                json_encode($preflight, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                $actorId > 0 ? $actorId : null,
            ]);
        }
    }
    if ($update->rowCount() < 1 && trim((string) ($current['integrity_review_notes'] ?? '')) === $notes) {
        return ['ok' => true, 'message' => $hasReviewHistory ? 'Revision de integridad archivada en historial.' : 'Revision de integridad sin cambios.'];
    }

    return ['ok' => true, 'message' => $hasReviewHistory ? 'Revision de integridad guardada y añadida al historial.' : 'Revision de integridad guardada.'];
} catch (Throwable $e) {
    error_log('[energia] save_liquidacion_integrity_review: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la revision de integridad.'];
}
