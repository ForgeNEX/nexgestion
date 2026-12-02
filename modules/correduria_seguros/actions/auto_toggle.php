<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_comunicaciones.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * COMUNICACIONES · activar/desactivar regla de automatización.
 * POST id (+active=0|1 opcional; sin él, invierte el estado actual).
 * Al activar exige que la plantilla vinculada exista y esté activa.
 */
require_once __DIR__ . '/../includes/helpers.php';

cs_require('gestionar');
$id   = (int)($_POST['id'] ?? 0);
$rule = cs_fetch('cs_automation_rules', $id);
if (!$rule) return ['ok' => false, 'msg' => 'Automatización no encontrada.', 'type' => 'error'];

$to = isset($_POST['active']) ? ((int)$_POST['active'] ? 1 : 0) : ((int)$rule['is_active'] ? 0 : 1);

if ($to === 1) {
    $tpl = $rule['template_id'] ? cs_fetch('cs_communication_templates', (int)$rule['template_id']) : null;
    if (!$tpl) return ['ok' => false, 'msg' => 'La regla no tiene plantilla vinculada: edítala antes de activarla.', 'type' => 'error'];
    if (!(int)$tpl['is_active']) {
        return ['ok' => false, 'msg' => 'La plantilla «' . $tpl['name'] . '» está inactiva: actívala antes de activar la regla.', 'type' => 'error'];
    }
}

$pdo->prepare('UPDATE cs_automation_rules SET is_active = ? WHERE id = ?')->execute([$to, $id]);
cs_audit_diff('comunicaciones', $id, $rule, ['is_active' => $to], ['is_active' => 1]);

return ['ok' => true, 'id' => $id, 'active' => $to,
        'msg' => 'Automatización «' . $rule['name'] . '» ' . ($to ? 'activada' : 'desactivada') . '.'];
