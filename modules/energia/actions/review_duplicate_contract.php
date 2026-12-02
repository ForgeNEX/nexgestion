<?php
require_once __DIR__ . '/_guard.php';
$guard = energia_action_bootstrap(__FILE__, ['energia_contratos.eliminar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/_common.php';
if (!energia_db_has_tables($pdo)) {
    return ['ok' => false, 'error' => 'El modulo no esta instalado.'];
}
if (!energia_table_has_column($pdo, 'mod_energia_contratos', 'bloqueado')) {
    return ['ok' => false, 'error' => 'La cola de duplicados no esta disponible hasta aplicar la migracion correspondiente.'];
}
$reviewId = (int) ($_POST['review_id'] ?? 0);
$decision = strtolower(trim((string) ($_POST['decision'] ?? '')));
$notes = trim((string) ($_POST['notes'] ?? ''));
if ($reviewId <= 0 || !in_array($decision, ['aprobar', 'rechazar'], true)) {
    return ['ok' => false, 'error' => 'Solicitud invalida.'];
}
$actorId = (int) ($GLOBALS['current_user_id'] ?? $_SESSION['user_id'] ?? 0);
$groupId = (int) ($GLOBALS['current_group_id'] ?? $_SESSION['group_id'] ?? 0);
try {
    $stmt = $pdo->prepare('
        SELECT d.*, c.contrato_ref, c.cliente_nombre
        FROM mod_energia_desbloqueos d
        INNER JOIN mod_energia_contratos c ON c.id = d.contrato_id
        WHERE d.id = ? AND d.estado = "pendiente"
        LIMIT 1
    ');
    $stmt->execute([$reviewId]);
    $review = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$review) {
        return ['ok' => false, 'error' => 'Revisión no encontrada o ya procesada.'];
    }
    if (!energia_contract_is_accessible($pdo, (int) ($review['contrato_id'] ?? 0), $actorId, $groupId ?: null, false)) {
        return ['ok' => false, 'error' => 'Revisión no encontrada o fuera de tu alcance.'];
    }

    $newState = $decision === 'aprobar' ? 'aprobado' : 'rechazado';
    $pdo->beginTransaction();
    $updateReview = $pdo->prepare('UPDATE mod_energia_desbloqueos SET estado = ?, notas_revision = ?, reviewed_by = ?, reviewed_at = CURRENT_TIMESTAMP WHERE id = ?');
    $updateReview->execute([$newState, $notes !== '' ? $notes : null, $actorId, $reviewId]);

    if ($decision === 'aprobar') {
        $clearBlock = $pdo->prepare('UPDATE mod_energia_contratos SET bloqueado = 0, bloqueado_motivo = NULL, fecha_ultimo_cambio = CURRENT_TIMESTAMP WHERE id = ?');
        $clearBlock->execute([(int) ($review['contrato_id'] ?? 0)]);
        energia_event($pdo, (int) ($review['contrato_id'] ?? 0), 'contrato_desbloqueado', 'Contrato desbloqueado tras revisión de duplicado', $actorId, ['notes' => $notes]);
    } else {
        energia_event($pdo, (int) ($review['contrato_id'] ?? 0), 'contrato_bloqueo_confirmado', 'Bloqueo por duplicado confirmado', $actorId, ['notes' => $notes]);
    }
    $pdo->commit();
    return ['ok' => true, 'message' => $decision === 'aprobar' ? 'Contrato desbloqueado.' : 'Bloqueo confirmado.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[energia] review_duplicate_contract: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo procesar la revisión.'];
}
