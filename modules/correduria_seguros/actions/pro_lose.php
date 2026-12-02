<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_prospectos.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * PROSPECTOS · marcar como perdido.
 * POST id, reason (clave de cs_lost_reasons), comment (opcional → queda como
 * comunicación en el timeline). stage→perdido + probability 0 + lost_reason,
 * audita etapa y motivo. {ok,msg} para el modal de la vista.
 */
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/mod_prospectos.php';

cs_require('editar');

$id      = (int)($_POST['id'] ?? 0);
$reason  = trim((string)($_POST['reason'] ?? ''));
$comment = trim((string)($_POST['comment'] ?? ''));

$p = cs_fetch('cs_prospectos', $id);
if (!$p) return ['ok' => false, 'msg' => 'Prospecto no encontrado.', 'type' => 'error'];
if (!isset(cs_lost_reasons()[$reason])) {
    return ['ok' => false, 'msg' => 'Selecciona un motivo de pérdida válido.', 'type' => 'error'];
}

$pdo->prepare("UPDATE cs_prospectos
               SET stage = 'perdido', probability = 0, lost_reason = ?,
                   stage_changed_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP
               WHERE id = ?")
    ->execute([$reason, $id]);

if ($p['stage'] !== 'perdido') cs_audit('prospectos', $id, 'editar', 'stage', $p['stage'], 'perdido');
if ((string)$p['lost_reason'] !== $reason) cs_audit('prospectos', $id, 'editar', 'lost_reason', $p['lost_reason'], $reason);

if ($comment !== '') {
    cs_log_comm([
        'prospect_id' => $id, 'agent_id' => $p['agent_id'] ?: null, 'channel' => 'otro',
        'subject' => 'Prospecto marcado como perdido (' . cs_lost_reasons()[$reason] . ')',
        'body' => $comment, 'outcome' => 'perdido',
    ]);
}

return ['ok' => true, 'msg' => 'Prospecto «' . cs_pro_name($p) . '» marcado como perdido: ' . cs_lost_reasons()[$reason] . '.'];
