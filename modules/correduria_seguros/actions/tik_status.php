<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_tickets.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * TICKETS · cambio de estado con transiciones validadas (cs_tik_transitions):
 * resolver exige respuesta previa en el hilo o notas de resolución; cerrar
 * solo desde «Resuelto» (fija closed_at); reabrir vuelve a «Abierto» y limpia
 * el cierre. POST id + status (+note, resolution_notes). Audita y notifica.
 */
require_once __DIR__ . '/../includes/mod_tickets.php';

cs_require('editar');
$id  = (int)($_POST['id'] ?? 0);
$tik = cs_fetch('cs_tickets', $id);
if (!$tik) return ['ok' => false, 'msg' => 'Ticket no encontrado.', 'type' => 'error'];

$status = (string)($_POST['status'] ?? '');
if (!isset(cs_ticket_statuses()[$status])) {
    return ['ok' => false, 'errors' => ['status' => 'Selecciona el nuevo estado.'], 'old' => $_POST,
            'msg' => 'Estado no válido.', 'type' => 'error'];
}
if ($status === $tik['status']) {
    return ['ok' => false, 'msg' => 'El ticket ya está en «' . cs_ticket_statuses()[$status]['label'] . '».', 'type' => 'error'];
}
$allowed = cs_tik_transitions()[$tik['status']] ?? [];
if (!in_array($status, $allowed, true)) {
    return ['ok' => false, 'errors' => ['status' => 'Transición no permitida.'], 'old' => $_POST,
            'msg' => 'No se puede pasar de «' . (cs_ticket_statuses()[$tik['status']]['label'] ?? $tik['status'])
                   . '» a «' . cs_ticket_statuses()[$status]['label'] . '».', 'type' => 'error'];
}

$note     = trim((string)($_POST['note'] ?? ''));
$resNotes = trim((string)($_POST['resolution_notes'] ?? ''));

$after = ['status' => $status];
if ($status === 'resuelto') {
    $nResp = (int)$pdo->query('SELECT COUNT(*) FROM cs_ticket_responses WHERE ticket_id = ' . $id)->fetchColumn();
    if ($nResp === 0 && $resNotes === '') {
        return ['ok' => false, 'errors' => ['resolution_notes' => 'Para resolver sin respuestas en el hilo, escribe las notas de resolución.'],
                'old' => $_POST, 'msg' => 'Resolver exige una respuesta previa o notas de resolución.', 'type' => 'error'];
    }
    $after['resolved_at'] = date('Y-m-d H:i:s');
    if ($resNotes !== '') $after['resolution_notes'] = $resNotes;
} elseif ($status === 'cerrado') {
    // cs_tik_transitions ya garantiza que solo se llega aquí desde «resuelto»
    $after['closed_at'] = date('Y-m-d H:i:s');
} elseif ($status === 'abierto' && in_array($tik['status'], ['resuelto', 'cerrado'], true)) {
    // reapertura: limpiar el cierre anterior
    $after['resolved_at'] = null;
    $after['closed_at']   = null;
}

$set = implode(', ', array_map(fn($k) => "$k = ?", array_keys($after)));
$pdo->prepare("UPDATE cs_tickets SET {$set}, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
    ->execute([...array_values($after), $id]);
cs_audit_diff('tickets', $id, $tik, $after, array_fill_keys(array_keys($after), true));
if ($note !== '') cs_audit('tickets', $id, 'cambiar_estado', 'nota', null, $note);

$oldLabel = cs_ticket_statuses()[$tik['status']]['label'] ?? $tik['status'];
$newLabel = cs_ticket_statuses()[$status]['label'];
$isReopen = $status === 'abierto' && in_array($tik['status'], ['resuelto', 'cerrado'], true);
cs_notify(1, 'ticket',
    'Ticket ' . $tik['ticket_number'] . ($isReopen ? ' reabierto' : ' → ' . strtolower($newLabel)),
    (string)$tik['client_name_cache'] . ($note !== '' ? ' · ' . $note : ''),
    'router.php?view=correduria_ticket_detalle&id=' . $id);

return ['ok' => true, 'id' => $id,
        'msg' => 'Ticket ' . $tik['ticket_number'] . ': «' . $oldLabel . '» → «' . $newLabel . '».'];
