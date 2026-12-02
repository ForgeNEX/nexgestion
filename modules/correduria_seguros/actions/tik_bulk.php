<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_tickets.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * TICKETS · acciones en bloque: op=status|assign|priority sobre ids[].
 * status aplica los mismos efectos que tik_status (resolved_at/closed_at,
 * reapertura limpia el cierre) pero sin exigir transición fila a fila;
 * assign pasa los «Abiertos» a «En proceso».
 */
require_once __DIR__ . '/../includes/mod_tickets.php';

cs_require('editar');
$op  = (string)($_POST['op'] ?? '');
$ids = array_values(array_filter(array_map('intval', (array)($_POST['ids'] ?? []))));
if (!$ids) return ['ok' => false, 'msg' => 'No hay tickets seleccionados.', 'type' => 'error'];
$in = implode(',', $ids);

switch ($op) {
    case 'status':
        $status = (string)($_POST['status'] ?? '');
        if (!isset(cs_ticket_statuses()[$status])) return ['ok' => false, 'msg' => 'Estado no válido.', 'type' => 'error'];
        $now = date('Y-m-d H:i:s');
        $extra = '';
        if ($status === 'resuelto') {
            $extra = ", resolved_at = COALESCE(resolved_at, " . $pdo->quote($now) . ")";
        } elseif ($status === 'cerrado') {
            $extra = ", resolved_at = COALESCE(resolved_at, " . $pdo->quote($now) . "), closed_at = COALESCE(closed_at, " . $pdo->quote($now) . ")";
        } elseif (in_array($status, cs_tik_open_states(), true)) {
            $extra = ', resolved_at = NULL, closed_at = NULL';
        }
        $pdo->exec("UPDATE cs_tickets SET status = " . $pdo->quote($status) . "{$extra}, updated_at = CURRENT_TIMESTAMP
                    WHERE id IN ({$in}) AND status != " . $pdo->quote($status));
        foreach ($ids as $tid) cs_audit('tickets', $tid, 'cambiar_estado', 'status', null, $status);
        return ['ok' => true, 'msg' => count($ids) . ' ticket(s) cambiados a «' . cs_ticket_statuses()[$status]['label'] . '».'];

    case 'assign':
        $agentId = (int)($_POST['agent_id'] ?? 0);
        $agent = cs_fetch('cs_agents', $agentId, true);
        if (!$agent) return ['ok' => false, 'msg' => 'Agente no válido.', 'type' => 'error'];
        $pdo->exec("UPDATE cs_tickets SET agent_id = {$agentId},
                        status = CASE WHEN status = 'abierto' THEN 'en_proceso' ELSE status END,
                        updated_at = CURRENT_TIMESTAMP
                    WHERE id IN ({$in})");
        foreach ($ids as $tid) cs_audit('tickets', $tid, 'editar', 'agent_id', null, (string)$agentId);
        return ['ok' => true, 'msg' => count($ids) . ' ticket(s) asignados a ' . cs_agent_name($agent) . '.'];

    case 'priority':
        $priority = (string)($_POST['priority'] ?? '');
        if (!isset(cs_priorities()[$priority])) return ['ok' => false, 'msg' => 'Prioridad no válida.', 'type' => 'error'];
        $pdo->exec("UPDATE cs_tickets SET priority = " . $pdo->quote($priority) . ", updated_at = CURRENT_TIMESTAMP WHERE id IN ({$in})");
        foreach ($ids as $tid) cs_audit('tickets', $tid, 'editar', 'priority', null, $priority);
        return ['ok' => true, 'msg' => count($ids) . ' ticket(s) con prioridad «' . cs_priorities()[$priority]['label'] . '».'];
}
return ['ok' => false, 'msg' => 'Operación no reconocida.', 'type' => 'error'];
