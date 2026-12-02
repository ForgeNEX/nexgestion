<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_comunicaciones.crear'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * COMUNICACIONES · planificar una comunicación futura.
 * POST channel + scheduled_at (datetime-local, futuro) + (client_id |
 * prospect_id) + agent_id? + subject? + body?.
 * Inserta con status «planificada» (cs_log_comm) y crea la tarea de
 * seguimiento en MOD-11 vía cs_task_create (due_date + due_time). Flash-array.
 */
require_once __DIR__ . '/../includes/helpers.php';

cs_require('crear');
$in = fn(string $k) => trim((string)($_POST[$k] ?? ''));

$channel = $in('channel');
if (!isset(cs_channels()[$channel])) {
    return ['ok' => false, 'msg' => 'Canal de comunicación no válido.', 'type' => 'error'];
}
$chLabel = cs_channels()[$channel]['label'];

$schRaw = str_replace('T', ' ', $in('scheduled_at'));
$ts = $schRaw !== '' ? strtotime($schRaw) : false;
if (!$ts) {
    return ['ok' => false, 'msg' => 'Indica una fecha y hora válidas para la comunicación.', 'type' => 'error'];
}
if ($ts <= time()) {
    return ['ok' => false, 'msg' => 'La fecha planificada debe ser futura.', 'type' => 'error'];
}
$schSql = date('Y-m-d H:i:s', $ts);

$clientId = (int)($_POST['client_id'] ?? 0) ?: null;
if ($clientId && !cs_fetch('cs_clients', $clientId, true)) {
    return ['ok' => false, 'msg' => 'El cliente seleccionado no existe.', 'type' => 'error'];
}
$prospectId = (int)($_POST['prospect_id'] ?? 0) ?: null;
if ($prospectId && !cs_fetch('cs_prospectos', $prospectId, true)) {
    return ['ok' => false, 'msg' => 'El prospecto seleccionado no existe.', 'type' => 'error'];
}
if (!$clientId && !$prospectId) {
    return ['ok' => false, 'msg' => 'Indica el cliente o el prospecto a contactar.', 'type' => 'error'];
}

$policyId    = (int)($_POST['policy_id'] ?? 0) ?: null;
if ($policyId && !cs_fetch('cs_polizas', $policyId, true)) $policyId = null;
$siniestroId = (int)($_POST['siniestro_id'] ?? 0) ?: null;
if ($siniestroId && !cs_fetch('cs_siniestros', $siniestroId, true)) $siniestroId = null;

$agentId = cs_role() === 'agente' ? cs_agent_id() : ((int)($_POST['agent_id'] ?? 0) ?: null);
if ($agentId && !cs_fetch('cs_agents', $agentId, true)) $agentId = null;

$subject = $in('subject') ?: null;
$body    = $in('body') ?: null;

// Nombre del contacto para título de la tarea
$who = '';
if ($clientId)       { $who = cs_client_name(cs_fetch('cs_clients', $clientId, true)); }
elseif ($prospectId) { $p = cs_fetch('cs_prospectos', $prospectId, true);
                       $who = trim(($p['first_name'] ?? '') . ' ' . ($p['last_name'] ?? '')) ?: ((string)($p['company_name'] ?? '') ?: (string)($p['lead_number'] ?? '')); }

$id = cs_log_comm([
    'client_id' => $clientId, 'policy_id' => $policyId, 'siniestro_id' => $siniestroId,
    'prospect_id' => $prospectId, 'agent_id' => $agentId,
    'channel' => $channel, 'direction' => 'saliente',
    'subject' => $subject, 'body' => $body,
    'scheduled_at' => $schSql, 'completed_at' => null, 'status' => 'planificada',
]);
cs_audit('comunicaciones', $id, 'planificar', 'scheduled_at', null, $schSql);

// Tarea de seguimiento (MOD-11)
$taskType = match ($channel) {
    'llamada' => 'llamada',
    'reunion' => 'reunion',
    'email'   => 'email',
    default   => 'gestion',
};
cs_task_create([
    'title'       => ucfirst($chLabel) . ' planificada' . ($who !== '' ? ': ' . $who : ''),
    'description' => ($subject ? $subject . '. ' : '') . ($body ?: ''),
    'task_type'   => $taskType,
    'priority'    => 'media',
    'assigned_to' => $agentId,
    'client_id'   => $clientId,
    'policy_id'   => $policyId,
    'siniestro_id'=> $siniestroId,
    'prospect_id' => $prospectId,
    'due_date'    => date('Y-m-d', $ts),
    'due_time'    => date('H:i', $ts),
]);

return ['ok' => true, 'id' => $id,
        'msg' => 'Comunicación (' . $chLabel . ') planificada para el ' . cs_datetime_es($schSql) . '. Tarea de seguimiento creada.'];
