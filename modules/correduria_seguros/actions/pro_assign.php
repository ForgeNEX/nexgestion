<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_prospectos.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * PROSPECTOS · asignar agente.
 * POST agent_id (0 = quitar asignación) + id o ids[] (bulk de la lista).
 * Audita cada prospecto. {ok,msg} — la vista recarga la región.
 */
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/mod_prospectos.php';

cs_require('editar');

$agentId = (int)($_POST['agent_id'] ?? 0);
$ids = array_values(array_filter(array_map('intval', (array)($_POST['ids'] ?? []))));
if (!$ids && (int)($_POST['id'] ?? 0) > 0) $ids = [(int)$_POST['id']];
if (!$ids) return ['ok' => false, 'msg' => 'No hay prospectos seleccionados.', 'type' => 'error'];

$agent = null;
if ($agentId > 0) {
    $agent = cs_fetch('cs_agents', $agentId, true);
    if (!$agent) return ['ok' => false, 'msg' => 'Agente no válido.', 'type' => 'error'];
}

$in = implode(',', $ids);
$pdo->exec("UPDATE cs_prospectos SET agent_id = " . ($agentId > 0 ? $agentId : 'NULL')
         . ", updated_at = CURRENT_TIMESTAMP WHERE id IN ({$in}) AND deleted_at IS NULL");
foreach ($ids as $pid) cs_audit('prospectos', $pid, 'editar', 'agent_id', null, $agentId > 0 ? (string)$agentId : null);

return ['ok' => true, 'msg' => $agent
    ? count($ids) . ' prospecto(s) asignados a ' . cs_agent_name($agent) . '.'
    : 'Asignación de agente quitada de ' . count($ids) . ' prospecto(s).'];
