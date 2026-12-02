<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_clientes.bulk'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** CLIENTES · acciones en bloque: op=status|assign sobre ids[]. */
require_once __DIR__ . '/../includes/helpers.php';

cs_require('bulk');
$op  = (string)($_POST['op'] ?? '');
$ids = array_values(array_filter(array_map('intval', (array)($_POST['ids'] ?? []))));
if (!$ids) return ['ok' => false, 'msg' => 'No hay clientes seleccionados.', 'type' => 'error'];
$in = implode(',', $ids);

switch ($op) {
    case 'status':
        $status = (string)($_POST['status'] ?? '');
        if (!isset(cs_client_statuses()[$status])) return ['ok' => false, 'msg' => 'Estado no válido.', 'type' => 'error'];
        $pdo->exec("UPDATE cs_clients SET status = " . $pdo->quote($status) . ", updated_at = CURRENT_TIMESTAMP WHERE id IN ({$in}) AND deleted_at IS NULL");
        foreach ($ids as $cid) cs_audit('clientes', $cid, 'cambiar_estado', 'status', null, $status);
        return ['ok' => true, 'msg' => count($ids) . ' cliente(s) cambiados a «' . cs_client_statuses()[$status]['label'] . '».'];

    case 'assign':
        $agentId = (int)($_POST['agent_id'] ?? 0);
        $agent = cs_fetch('cs_agents', $agentId, true);
        if (!$agent) return ['ok' => false, 'msg' => 'Agente no válido.', 'type' => 'error'];
        $pdo->exec("UPDATE cs_clients SET agent_id = {$agentId}, updated_at = CURRENT_TIMESTAMP WHERE id IN ({$in}) AND deleted_at IS NULL");
        foreach ($ids as $cid) cs_audit('clientes', $cid, 'editar', 'agent_id', null, (string)$agentId);
        return ['ok' => true, 'msg' => count($ids) . ' cliente(s) asignados a ' . cs_agent_name($agent) . '.'];
}
return ['ok' => false, 'msg' => 'Operación no reconocida.', 'type' => 'error'];
