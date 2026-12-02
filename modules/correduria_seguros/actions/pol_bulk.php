<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_polizas.bulk'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * PÓLIZAS · acciones en bloque (patrón cli_bulk): op=status|assign|delete
 * sobre ids[]. El listado envía las tres desde la bulk-bar.
 *  - status: cambio validado; a cancelada cierra renovaciones vivas (motivo «Otro»)
 *  - assign: reasignación de agente (refresca agent_name_cache)
 *  - delete: borrado suave + cancelación de renovaciones vivas
 */
require_once __DIR__ . '/../includes/helpers.php';

cs_require('bulk');
$op  = (string)($_POST['op'] ?? '');
$ids = array_values(array_filter(array_map('intval', (array)($_POST['ids'] ?? []))));
if (!$ids) return ['ok' => false, 'msg' => 'No hay pólizas seleccionadas.', 'type' => 'error'];
$in = implode(',', $ids);

switch ($op) {
    case 'status':
        $status = (string)($_POST['status'] ?? '');
        if (!isset(cs_policy_statuses()[$status])) return ['ok' => false, 'msg' => 'Estado no válido.', 'type' => 'error'];
        $pdo->exec("UPDATE cs_polizas SET status = " . $pdo->quote($status) . ", updated_at = CURRENT_TIMESTAMP WHERE id IN ({$in}) AND deleted_at IS NULL");
        foreach ($ids as $pid) {
            cs_audit('polizas', $pid, 'cambiar_estado', 'status', null, $status);
            if (in_array($status, ['activa', 'pendiente'], true)) cs_commission_calculate($pid);
        }
        if ($status === 'cancelada') {
            foreach ($ids as $pid) cs_audit('polizas', $pid, 'cambiar_estado', 'cancel_reason', null, cs_cancel_reasons()['otro']);
            $pdo->exec("UPDATE cs_renovaciones SET status = 'cancelado', cancelled_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP
                        WHERE policy_id IN ({$in}) AND status IN ('pendiente','contactado','en_negociacion')");
        }
        return ['ok' => true, 'msg' => count($ids) . ' póliza(s) cambiadas a «' . cs_policy_statuses()[$status]['label'] . '».'];

    case 'assign':
        $agentId = (int)($_POST['agent_id'] ?? 0);
        $agent = cs_fetch('cs_agents', $agentId, true);
        if (!$agent) return ['ok' => false, 'msg' => 'Agente no válido.', 'type' => 'error'];
        $pdo->exec("UPDATE cs_polizas SET agent_id = {$agentId}, agent_name_cache = " . $pdo->quote(cs_agent_name($agent)) . ", updated_at = CURRENT_TIMESTAMP WHERE id IN ({$in}) AND deleted_at IS NULL");
        foreach ($ids as $pid) cs_audit('polizas', $pid, 'editar', 'agent_id', null, (string)$agentId);
        return ['ok' => true, 'msg' => count($ids) . ' póliza(s) asignadas a ' . cs_agent_name($agent) . '.'];

    case 'delete':
        cs_require('eliminar');
        $pdo->exec("UPDATE cs_polizas SET deleted_at = CURRENT_TIMESTAMP WHERE id IN ({$in}) AND deleted_at IS NULL");
        foreach ($ids as $pid) cs_audit('polizas', $pid, 'eliminar', null, null, null);
        $pdo->exec("UPDATE cs_renovaciones SET status = 'cancelado', cancelled_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP
                    WHERE policy_id IN ({$in}) AND status IN ('pendiente','contactado','en_negociacion')");
        return ['ok' => true, 'msg' => count($ids) . ' póliza(s) eliminadas (borrado suave, restaurables desde la papelera).'];
}
return ['ok' => false, 'msg' => 'Operación no reconocida.', 'type' => 'error'];
