<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_comunicaciones.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * COMUNICACIONES · eliminar plantilla.
 * Sin deleted_at: borrado definitivo. Las reglas de automatización que la
 * usaban quedan sin plantilla (template_id NULL) y dejan de enviar.
 */
require_once __DIR__ . '/../includes/helpers.php';

cs_require('gestionar');
$id  = (int)($_POST['id'] ?? 0);
$tpl = cs_fetch('cs_communication_templates', $id);
if (!$tpl) return ['ok' => false, 'msg' => 'Plantilla no encontrada.', 'type' => 'error'];

$stR = $pdo->prepare('SELECT COUNT(*) FROM cs_automation_rules WHERE template_id = ?');
$stR->execute([$id]);
$nRules = (int)$stR->fetchColumn();
if ($nRules > 0) {
    $pdo->prepare('UPDATE cs_automation_rules SET template_id = NULL, is_active = 0 WHERE template_id = ?')->execute([$id]);
}
$pdo->prepare('DELETE FROM cs_communication_templates WHERE id = ?')->execute([$id]);
cs_audit('comunicaciones', $id, 'eliminar', 'template', $tpl['name'], null);

$extra = $nRules > 0 ? ' Se han desactivado ' . $nRules . ' automatización(es) que la usaban.' : '';
return ['ok' => true, 'msg' => 'Plantilla «' . $tpl['name'] . '» eliminada.' . $extra];
