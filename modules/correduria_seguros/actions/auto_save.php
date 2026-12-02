<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_comunicaciones.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * COMUNICACIONES · crear/editar regla de automatización (cs_automation_rules).
 * POST id=0|N + name + trigger_event + template_id + is_active.
 * Valida que la plantilla exista y esté activa. Flash-array.
 */
require_once __DIR__ . '/../includes/helpers.php';

cs_require('gestionar');
$in = fn(string $k) => trim((string)($_POST[$k] ?? ''));
$id = (int)($_POST['id'] ?? 0);

// Eventos de disparo admitidos (mismo catálogo que la vista)
$autoEvents = [
    'policy_expiring' => 'Póliza próxima a vencer',
    'client_created'  => 'Nuevo cliente creado',
    'claim_opened'    => 'Siniestro abierto',
    'claim_resolved'  => 'Siniestro resuelto',
    'invoice_overdue' => 'Recibo vencido',
    'birthday'        => 'Cumpleaños del cliente',
];

$name = $in('name');
if ($name === '') return ['ok' => false, 'msg' => 'El nombre de la regla es obligatorio.', 'type' => 'error'];

$event = $in('trigger_event');
if (!isset($autoEvents[$event])) {
    return ['ok' => false, 'msg' => 'Selecciona un evento de disparo válido.', 'type' => 'error'];
}

$templateId = (int)($_POST['template_id'] ?? 0);
$tpl = $templateId > 0 ? cs_fetch('cs_communication_templates', $templateId) : null;
if (!$tpl) {
    return ['ok' => false, 'msg' => 'La plantilla seleccionada no existe.', 'type' => 'error'];
}
if (!(int)$tpl['is_active']) {
    return ['ok' => false, 'msg' => 'La plantilla «' . $tpl['name'] . '» está inactiva: actívala antes de usarla en una automatización.', 'type' => 'error'];
}

$active = (int)($_POST['is_active'] ?? 0) ? 1 : 0;
$data = ['name' => $name, 'trigger_event' => $event, 'template_id' => $templateId, 'is_active' => $active];

if ($id > 0) {
    $before = cs_fetch('cs_automation_rules', $id);
    if (!$before) return ['ok' => false, 'msg' => 'Automatización no encontrada.', 'type' => 'error'];
    $set = implode(', ', array_map(fn($k) => "$k = ?", array_keys($data)));
    $pdo->prepare("UPDATE cs_automation_rules SET {$set} WHERE id = ?")->execute([...array_values($data), $id]);
    cs_audit_diff('comunicaciones', $id, $before, $data, array_fill_keys(array_keys($data), true));
    $msg = 'Automatización «' . $name . '» actualizada correctamente.';
} else {
    $pdo->prepare('INSERT INTO cs_automation_rules (name, trigger_event, template_id, is_active) VALUES (?,?,?,?)')
        ->execute(array_values($data));
    $id = (int)$pdo->lastInsertId();
    cs_audit('comunicaciones', $id, 'crear', 'automation_rule', null, $name);
    $msg = 'Automatización «' . $name . '» creada correctamente.';
}

return ['ok' => true, 'id' => $id, 'msg' => $msg];
