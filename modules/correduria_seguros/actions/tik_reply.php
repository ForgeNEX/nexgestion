<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_tickets.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * TICKETS · respuesta del hilo.
 * POST id + message + is_internal(0/1). La primera respuesta visible al
 * cliente marca first_response_at; si el ticket estaba «Pendiente cliente»
 * vuelve a «En proceso». Las respuestas visibles dejan rastro en
 * Comunicaciones (MOD-10) y notifican.
 */
require_once __DIR__ . '/../includes/helpers.php';

cs_require('editar');
$id  = (int)($_POST['id'] ?? 0);
$tik = cs_fetch('cs_tickets', $id);
if (!$tik) return ['ok' => false, 'msg' => 'Ticket no encontrado.', 'type' => 'error'];
if ($tik['status'] === 'cerrado') {
    return ['ok' => false, 'msg' => 'El ticket está cerrado: reábrelo antes de responder.', 'type' => 'error'];
}

$message  = trim((string)($_POST['message'] ?? ''));
$internal = (int)($_POST['is_internal'] ?? 0) ? 1 : 0;
if ($message === '') {
    return ['ok' => false, 'errors' => ['message' => 'Escribe el texto de la respuesta.'], 'old' => $_POST,
            'msg' => 'La respuesta no puede estar vacía.', 'type' => 'error'];
}

$author = (string)($_SESSION['user_name'] ?? '');
if ($author === '' && cs_role() === 'agente') {
    $a = cs_fetch('cs_agents', cs_agent_id(), true);
    if ($a) $author = cs_agent_name($a);
}
if ($author === '') $author = 'Admin';

$pdo->prepare('INSERT INTO cs_ticket_responses (ticket_id, user_id, author_name, is_client_visible, message) VALUES (?,?,?,?,?)')
    ->execute([$id, (int)($_SESSION['user_id'] ?? 1), $author, $internal ? 0 : 1, $message]);

$after = [];
if (!$internal && empty($tik['first_response_at'])) $after['first_response_at'] = date('Y-m-d H:i:s');
if ($tik['status'] === 'pendiente_cliente') $after['status'] = 'en_proceso';

$set = $after ? implode(', ', array_map(fn($k) => "$k = ?", array_keys($after))) . ', ' : '';
$pdo->prepare("UPDATE cs_tickets SET {$set}updated_at = CURRENT_TIMESTAMP WHERE id = ?")
    ->execute([...array_values($after), $id]);
if (isset($after['status'])) cs_audit_diff('tickets', $id, $tik, $after, ['status' => true]);
cs_audit('tickets', $id, 'responder', $internal ? 'nota_interna' : 'respuesta', null,
    mb_substr($message, 0, 120));

if (!$internal) {
    if (cs_module_active('COMUNICACIONES')) {
        cs_log_comm([
            'client_id' => $tik['client_id'] !== null ? (int)$tik['client_id'] : null,
            'policy_id' => $tik['policy_id'] !== null ? (int)$tik['policy_id'] : null,
            'siniestro_id' => $tik['siniestro_id'] !== null ? (int)$tik['siniestro_id'] : null,
            'agent_id' => $tik['agent_id'] !== null ? (int)$tik['agent_id'] : null,
            'channel' => $tik['origin'] === 'telefono' ? 'llamada' : 'email',
            'subject' => 'Respuesta ticket ' . $tik['ticket_number'], 'body' => $message,
        ]);
    }
    cs_notify(1, 'ticket', 'Respuesta en ticket ' . $tik['ticket_number'],
        (string)$tik['client_name_cache'] . ' · ' . mb_substr($message, 0, 80),
        'router.php?view=correduria_ticket_detalle&id=' . $id);
}

return ['ok' => true, 'id' => $id,
        'msg' => $internal ? 'Nota interna añadida al hilo.' : 'Respuesta registrada en ' . $tik['ticket_number'] . '.'];
