<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_tickets.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * TICKETS · asignación de agente.
 * POST id + agent_id (0 = quitar asignación). Un ticket «Abierto» pasa
 * automáticamente a «En proceso» al asignarle agente. Audita y notifica.
 */
require_once __DIR__ . '/../includes/helpers.php';

cs_require('editar');
$id  = (int)($_POST['id'] ?? 0);
$tik = cs_fetch('cs_tickets', $id);
if (!$tik) return ['ok' => false, 'msg' => 'Ticket no encontrado.', 'type' => 'error'];

$agentId = (int)($_POST['agent_id'] ?? 0);
$agent   = null;
if ($agentId > 0) {
    $agent = cs_fetch('cs_agents', $agentId, true);
    if (!$agent) return ['ok' => false, 'errors' => ['agent_id' => 'Agente no válido.'], 'old' => $_POST,
                         'msg' => 'Agente no válido.', 'type' => 'error'];
}
if ((int)$tik['agent_id'] === $agentId) {
    return ['ok' => false, 'msg' => $agentId > 0 ? 'El ticket ya está asignado a ' . cs_agent_name($agent) . '.' : 'El ticket ya está sin asignar.', 'type' => 'error'];
}

$after = ['agent_id' => $agentId > 0 ? $agentId : null];
if ($agentId > 0 && $tik['status'] === 'abierto') $after['status'] = 'en_proceso';

$set = implode(', ', array_map(fn($k) => "$k = ?", array_keys($after)));
$pdo->prepare("UPDATE cs_tickets SET {$set}, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
    ->execute([...array_values($after), $id]);
cs_audit_diff('tickets', $id, $tik, $after, array_fill_keys(array_keys($after), true));

if ($agentId > 0) {
    cs_notify(1, 'ticket', 'Ticket ' . $tik['ticket_number'] . ' asignado a ' . cs_agent_name($agent),
        (string)$tik['client_name_cache'] . ' · ' . $tik['title'],
        'router.php?view=correduria_ticket_detalle&id=' . $id);
    $msg = 'Ticket asignado a ' . cs_agent_name($agent)
         . (isset($after['status']) ? ' y pasado a «En proceso»' : '') . '.';
} else {
    $msg = 'Asignación retirada del ticket ' . $tik['ticket_number'] . '.';
}
return ['ok' => true, 'id' => $id, 'msg' => $msg];
