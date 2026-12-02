<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_comunicaciones.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * COMUNICACIONES · crear/editar plantilla (cs_communication_templates).
 * POST id=0|N + name + channel (email|whatsapp|carta) + trigger_event
 * (cs_trigger_events) + subject? + body + is_active + days_before?. Flash-array.
 */
require_once __DIR__ . '/../includes/helpers.php';

cs_require('gestionar');
$in = fn(string $k) => trim((string)($_POST[$k] ?? ''));
$id = (int)($_POST['id'] ?? 0);
$errors = [];

$name = $in('name');
if ($name === '') $errors['name'] = 'El nombre de la plantilla es obligatorio.';

$channel = $in('channel');
if (!in_array($channel, ['email', 'whatsapp', 'carta'], true)) $channel = 'email';

$event = $in('trigger_event');
if (!isset(cs_trigger_events()[$event])) $event = 'manual';

$subject = $in('subject') ?: null;
$body    = $in('body');
if ($body === '') $errors['body'] = 'El cuerpo del mensaje es obligatorio.';

$days = $in('days_before');
$days = ($days !== '' && (int)$days >= 0) ? (int)$days : null;
$active = (int)($_POST['is_active'] ?? 0) ? 1 : 0;

if ($errors) {
    return ['ok' => false, 'errors' => $errors, 'old' => $_POST,
            'msg' => implode(' ', $errors), 'type' => 'error'];
}

$data = [
    'name' => $name, 'channel' => $channel, 'trigger_event' => $event,
    'subject' => $subject, 'body' => $body, 'is_active' => $active, 'days_before' => $days,
];

if ($id > 0) {
    $before = cs_fetch('cs_communication_templates', $id);
    if (!$before) return ['ok' => false, 'msg' => 'Plantilla no encontrada.', 'type' => 'error'];
    $set = implode(', ', array_map(fn($k) => "$k = ?", array_keys($data)));
    $pdo->prepare("UPDATE cs_communication_templates SET {$set}, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
        ->execute([...array_values($data), $id]);
    cs_audit_diff('comunicaciones', $id, $before, $data, array_fill_keys(array_keys($data), true));
    $newId = $id;
    $msg = 'Plantilla «' . $name . '» actualizada correctamente.';
} else {
    $cols = implode(', ', array_keys($data));
    $ph   = implode(', ', array_fill(0, count($data), '?'));
    $pdo->prepare("INSERT INTO cs_communication_templates ({$cols}) VALUES ({$ph})")->execute(array_values($data));
    $newId = (int)$pdo->lastInsertId();
    cs_audit('comunicaciones', $newId, 'crear', 'template', null, $name);
    $msg = 'Plantilla «' . $name . '» creada correctamente.';
}

return ['ok' => true, 'id' => $newId, 'msg' => $msg];
