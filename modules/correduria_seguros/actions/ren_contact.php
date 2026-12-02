<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_renovaciones.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * RENOVACIONES · registrar contacto con el cliente.
 * POST id + channel (cs_channels) + note + next_date (opcionales).
 * Deja rastro en Comunicaciones vía cs_log_comm (el listado deriva de ahí el
 * "últ. contacto"), pasa la gestión pendiente → contactado y, si llega
 * next_date, crea una tarea de seguimiento para el agente. Flash-array.
 */
require_once __DIR__ . '/../includes/mod_renovaciones.php';

cs_require('gestionar');
$id  = (int)($_POST['id'] ?? 0);
$ren = cs_fetch('cs_renovaciones', $id);
if (!$ren) return ['ok' => false, 'msg' => 'Gestión de renovación no encontrada.', 'type' => 'error'];
if (!in_array($ren['status'], cs_ren_alive_states(), true)) {
    $label = cs_renewal_statuses()[$ren['status']]['label'] ?? $ren['status'];
    return ['ok' => false, 'msg' => 'La gestión ya está cerrada («' . $label . '»): no admite nuevos contactos.', 'type' => 'error'];
}

$channel = (string)($_POST['channel'] ?? '');
if (!isset(cs_channels()[$channel])) {
    return ['ok' => false, 'msg' => 'Canal de contacto no válido.', 'type' => 'error'];
}
$note     = trim((string)($_POST['note'] ?? ''));
$nextDate = trim((string)($_POST['next_date'] ?? ''));
if ($nextDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $nextDate)) {
    return ['ok' => false, 'msg' => 'La fecha de próxima acción no es válida.', 'type' => 'error'];
}
$chLabel = cs_channels()[$channel]['label'];

// Rastro en Comunicaciones (MOD-10): el listado saca de aquí el "últ. contacto"
cs_log_comm([
    'client_id' => $ren['client_id'] ?: null,
    'policy_id' => (int)$ren['policy_id'],
    'agent_id'  => $ren['agent_id'] ?: null,
    'channel'   => $channel,
    'direction' => 'saliente',
    'subject'   => 'Gestión de renovación ' . $ren['policy_number_cache'],
    'body'      => $note !== '' ? $note : null,
    'outcome'   => 'Contacto de renovación (' . $chLabel . ')' . ($nextDate !== '' ? ' · próxima acción ' . cs_date_es($nextDate) : ''),
]);
cs_audit('renovaciones', $id, 'contactar', 'channel', null, $channel);

$statusMsg = '';
if ($ren['status'] === 'pendiente') {
    $pdo->prepare("UPDATE cs_renovaciones SET status = 'contactado', updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$id]);
    cs_audit_diff('renovaciones', $id, $ren, ['status' => 'contactado'], ['status' => true]);
    $statusMsg = ' La gestión pasa a «Contactado».';
} else {
    $pdo->prepare("UPDATE cs_renovaciones SET updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$id]);
}

$taskMsg = '';
if ($nextDate !== '') {
    cs_task_create([
        'title'       => 'Seguimiento renovación ' . $ren['policy_number_cache'],
        'description' => 'Próxima acción de la gestión de renovación de ' . ($ren['client_name_cache'] ?: 'cliente')
                       . ' (vence ' . cs_date_es($ren['expiry_date']) . ').' . ($note !== '' ? ' Último contacto: ' . $note : ''),
        'task_type'   => $channel === 'reunion' ? 'reunion' : ($channel === 'email' ? 'email' : 'llamada'),
        'priority'    => $ren['risk_level'] === 'alto' ? 'alta' : 'media',
        'assigned_to' => $ren['agent_id'] ?: null,
        'client_id'   => $ren['client_id'] ?: null,
        'policy_id'   => (int)$ren['policy_id'],
        'due_date'    => $nextDate,
    ]);
    $taskMsg = ' Tarea de seguimiento creada para el ' . cs_date_es($nextDate) . '.';
}

return ['ok' => true, 'id' => $id,
        'msg' => 'Contacto (' . $chLabel . ') registrado en ' . $ren['policy_number_cache'] . '.' . $statusMsg . $taskMsg];
