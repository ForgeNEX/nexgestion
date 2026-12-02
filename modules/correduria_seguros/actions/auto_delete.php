<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_comunicaciones.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * COMUNICACIONES · eliminar regla de automatización.
 * Borrado definitivo (sin deleted_at); el histórico de cs_automation_log
 * se conserva con su rule_id como referencia.
 */
require_once __DIR__ . '/../includes/helpers.php';

cs_require('gestionar');
$id   = (int)($_POST['id'] ?? 0);
$rule = cs_fetch('cs_automation_rules', $id);
if (!$rule) return ['ok' => false, 'msg' => 'Automatización no encontrada.', 'type' => 'error'];

$pdo->prepare('DELETE FROM cs_automation_rules WHERE id = ?')->execute([$id]);
cs_audit('comunicaciones', $id, 'eliminar', 'automation_rule', $rule['name'], null);

return ['ok' => true, 'msg' => 'Automatización «' . $rule['name'] . '» eliminada. El histórico de envíos se conserva.'];
