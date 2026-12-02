<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_kanban.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';

$id      = (int)gpc_post('id', 0);
$stageId = (int)gpc_post('kanban_stage_id', 0);
if ($id <= 0 || $stageId <= 0) return ['ok' => false, 'error' => 'Parámetros requeridos.'];

try {
    $cur = $pdo->prepare('SELECT kanban_stage_id, section FROM mod_gpc_prospects WHERE id = ? LIMIT 1');
    $cur->execute([$id]);
    $row = $cur->fetch(PDO::FETCH_ASSOC);
    if (!$row) return ['ok' => false, 'error' => 'Prospecto no encontrado.'];

    $st = $pdo->prepare('SELECT name FROM mod_gpc_kanban_stages WHERE id = ? LIMIT 1');
    $st->execute([$stageId]);
    $stageName = (string)($st->fetchColumn() ?: '—');

    $pdo->prepare("UPDATE mod_gpc_prospects
        SET section = 'KANBAN', kanban_stage_id = ?, status = 'EN_KANBAN', updated_at = CURRENT_TIMESTAMP
        WHERE id = ?")
        ->execute([$stageId, $id]);

    gpc_log_event($pdo, $id, 'stage_changed', "Movido a etapa Kanban: $stageName", [
        'from_stage' => (int)$row['kanban_stage_id'], 'to_stage' => $stageId, 'from_section' => (string)$row['section'],
    ]);

    return ['ok' => true, 'message' => 'Tarjeta movida.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo mover: ' . $e->getMessage()];
}
