<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_calendario.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * TAREAS · acciones en bloque: op=status|priority|assign sobre ids[].
 * Nota: completar en bloque NO genera ocurrencias recurrentes (eso solo lo
 * hace task_complete, el flujo individual).
 */
require_once __DIR__ . '/../includes/helpers.php';

cs_require('editar');
$op  = (string)($_POST['op'] ?? '');
$ids = array_values(array_filter(array_map('intval', (array)($_POST['ids'] ?? []))));
if (!$ids) return ['ok' => false, 'msg' => 'No hay tareas seleccionadas.', 'type' => 'error'];
$in = implode(',', $ids);

switch ($op) {
    case 'status':
        $status = (string)($_POST['status'] ?? '');
        if (!isset(cs_task_statuses()[$status])) return ['ok' => false, 'msg' => 'Estado no válido.', 'type' => 'error'];
        $completed = $status === 'completada' ? "CURRENT_TIMESTAMP" : 'NULL';
        $pdo->exec("UPDATE cs_tasks SET status = " . $pdo->quote($status) . ", completed_at = {$completed}, updated_at = CURRENT_TIMESTAMP WHERE id IN ({$in})");
        foreach ($ids as $tid) cs_audit('tareas', $tid, 'cambiar_estado', 'status', null, $status);
        return ['ok' => true, 'msg' => count($ids) . ' tarea(s) cambiadas a «' . cs_task_statuses()[$status]['label'] . '».'];

    case 'priority':
        $priority = (string)($_POST['priority'] ?? '');
        if (!isset(cs_priorities()[$priority])) return ['ok' => false, 'msg' => 'Prioridad no válida.', 'type' => 'error'];
        $pdo->exec("UPDATE cs_tasks SET priority = " . $pdo->quote($priority) . ", updated_at = CURRENT_TIMESTAMP WHERE id IN ({$in})");
        foreach ($ids as $tid) cs_audit('tareas', $tid, 'editar', 'priority', null, $priority);
        return ['ok' => true, 'msg' => count($ids) . ' tarea(s) con prioridad «' . cs_priorities()[$priority]['label'] . '».'];

    case 'assign':
        $agentId = (int)($_POST['agent_id'] ?? 0);
        $agent = cs_fetch('cs_agents', $agentId, true);
        if (!$agent) return ['ok' => false, 'msg' => 'Agente no válido.', 'type' => 'error'];
        $pdo->exec("UPDATE cs_tasks SET assigned_to = {$agentId}, updated_at = CURRENT_TIMESTAMP WHERE id IN ({$in})");
        foreach ($ids as $tid) cs_audit('tareas', $tid, 'editar', 'assigned_to', null, (string)$agentId);
        return ['ok' => true, 'msg' => count($ids) . ' tarea(s) asignadas a ' . cs_agent_name($agent) . '.'];
}
return ['ok' => false, 'msg' => 'Operación no reconocida.', 'type' => 'error'];
