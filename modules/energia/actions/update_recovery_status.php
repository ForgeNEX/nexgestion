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
if (!energia_table_has_column($pdo, 'mod_energia_liquidacion_items', 'recovery_status')) {
    return ['ok' => false, 'error' => 'La auditoría de recuperaciones no está disponible temporalmente.'];
}
$itemId = (int) ($_POST['item_id'] ?? 0);
$status = strtolower(trim((string) ($_POST['recovery_status'] ?? '')));
$notes = trim((string) ($_POST['recovery_notes'] ?? ''));
if ($itemId <= 0) {
    return ['ok' => false, 'error' => 'Linea de recuperacion invalida.'];
}
if (!in_array($status, ['pendiente', 'aplicada', 'condonada'], true)) {
    return ['ok' => false, 'error' => 'Estado de recuperacion invalido.'];
}
try {
    $currentStmt = $pdo->prepare('SELECT id, contrato_id, liquidacion_id, recovery_status, recovery_notes FROM mod_energia_liquidacion_items WHERE id = ? AND tipo_linea = "recuperacion" LIMIT 1');
    $currentStmt->execute([$itemId]);
    $current = $currentStmt->fetch(PDO::FETCH_ASSOC);
    if (!$current) {
        return ['ok' => false, 'error' => 'Linea de recuperacion no encontrada.'];
    }
    $resolvedAt = $status === 'pendiente' ? null : date('Y-m-d H:i:s');
    $stmt = $pdo->prepare('UPDATE mod_energia_liquidacion_items SET recovery_status = ?, recovery_notes = ?, recovery_resolved_at = ? WHERE id = ? AND tipo_linea = "recuperacion"');
    $stmt->execute([$status, $notes !== '' ? $notes : null, $resolvedAt, $itemId]);
    if ($stmt->rowCount() < 1) {
        return ['ok' => false, 'error' => 'No se pudo actualizar la recuperacion.'];
    }
    $actorId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    $changes = [];
    if ((string) ($current['recovery_status'] ?? '') !== $status) {
        $changes[] = 'Estado recovery: ' . ((string) ($current['recovery_status'] ?? '') !== '' ? (string) $current['recovery_status'] : '-') . ' -> ' . $status;
    }
    if (trim((string) ($current['recovery_notes'] ?? '')) !== $notes) {
        $changes[] = 'Notas recovery actualizadas';
    }
    energia_event($pdo, (int) ($current['contrato_id'] ?? 0), 'recovery_status_actualizado', 'Recovery de liquidacion #' . (int) ($current['liquidacion_id'] ?? 0) . ' actualizada', $actorId, [
        'item_id' => (int) $itemId,
        'recovery_status' => $status,
        'changes' => $changes,
    ]);
    return ['ok' => true, 'message' => 'Recuperacion actualizada.'];
} catch (Throwable $e) {
    error_log('[energia] update_recovery_status: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo actualizar la recuperacion.'];
}
