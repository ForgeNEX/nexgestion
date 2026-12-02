<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_followup.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';
$id      = (int)gpc_post('id', 0);
$stageId = (int)gpc_post('followup_stage_id', 0);
if ($id <= 0 || $stageId <= 0) return ['ok' => false, 'error' => 'Parámetros requeridos.'];
try {
    $pdo->prepare("UPDATE mod_gpc_prospects
        SET section = 'FOLLOWUP', followup_stage_id = ?, status = 'EN_SEGUIMIENTO', updated_at = CURRENT_TIMESTAMP
        WHERE id = ?")
        ->execute([$stageId, $id]);
    gpc_log_event($pdo, $id, 'stage_changed', "Movido a etapa de seguimiento", ['followup_stage_id' => $stageId]);
    return ['ok' => true, 'message' => 'Movido a seguimiento.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo mover: ' . $e->getMessage()];
}
