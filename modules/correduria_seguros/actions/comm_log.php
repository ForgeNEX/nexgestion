<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_comunicaciones.crear'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * COMUNICACIONES · registrar una comunicación completada.
 * POST channel + direction + (client_id | prospect_id) + agent_id? + subject?
 * + body? + outcome? + duration_minutes? + policy_id? + siniestro_id?.
 * Inserta vía cs_log_comm (status completada, completed_at ahora). Flash-array.
 */
require_once __DIR__ . '/../includes/helpers.php';

cs_require('crear');
$in = fn(string $k) => trim((string)($_POST[$k] ?? ''));

$channel = $in('channel');
if (!isset(cs_channels()[$channel])) {
    return ['ok' => false, 'msg' => 'Canal de comunicación no válido.', 'type' => 'error'];
}
$direction = $in('direction');
if (!in_array($direction, ['saliente', 'entrante'], true)) $direction = 'saliente';

$clientId = (int)($_POST['client_id'] ?? 0) ?: null;
if ($clientId && !cs_fetch('cs_clients', $clientId, true)) {
    return ['ok' => false, 'msg' => 'El cliente seleccionado no existe.', 'type' => 'error'];
}
$prospectId = (int)($_POST['prospect_id'] ?? 0) ?: null;
if ($prospectId && !cs_fetch('cs_prospectos', $prospectId, true)) {
    return ['ok' => false, 'msg' => 'El prospecto seleccionado no existe.', 'type' => 'error'];
}
if (!$clientId && !$prospectId) {
    return ['ok' => false, 'msg' => 'Indica el cliente o el prospecto con quien se ha comunicado.', 'type' => 'error'];
}

$policyId    = (int)($_POST['policy_id'] ?? 0) ?: null;
if ($policyId && !cs_fetch('cs_polizas', $policyId, true)) $policyId = null;
$siniestroId = (int)($_POST['siniestro_id'] ?? 0) ?: null;
if ($siniestroId && !cs_fetch('cs_siniestros', $siniestroId, true)) $siniestroId = null;

$agentId = cs_role() === 'agente' ? cs_agent_id() : ((int)($_POST['agent_id'] ?? 0) ?: null);
if ($agentId && !cs_fetch('cs_agents', $agentId, true)) $agentId = null;

$dur = $in('duration_minutes');
$dur = ($dur !== '' && (int)$dur >= 0) ? (int)$dur : null;

$subject = $in('subject') ?: null;
$body    = $in('body') ?: null;
$outcome = $in('outcome') ?: null;
$chLabel = cs_channels()[$channel]['label'];

$id = cs_log_comm([
    'client_id' => $clientId, 'policy_id' => $policyId, 'siniestro_id' => $siniestroId,
    'prospect_id' => $prospectId, 'agent_id' => $agentId,
    'channel' => $channel, 'direction' => $direction,
    'subject' => $subject, 'body' => $body, 'outcome' => $outcome,
    'duration_minutes' => $dur,
]);
cs_audit('comunicaciones', $id, 'crear', null, null, $chLabel . ' · ' . ($subject ?: $outcome ?: $direction));

return ['ok' => true, 'id' => $id, 'msg' => 'Comunicación (' . $chLabel . ') registrada correctamente.'];
