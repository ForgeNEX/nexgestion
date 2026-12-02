<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_comunicaciones.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * COMUNICACIONES · envío de prueba de una plantilla.
 * POST id. Renderiza asunto y cuerpo con los datos de ejemplo
 * (cs_render_template + cs_tpl_sample_vars) y deja rastro en
 * cs_automation_log con status «test». No suma sent_count (no es un envío
 * real). Devuelve el asunto renderizado para el toast.
 */
require_once __DIR__ . '/../includes/mod_comunicaciones.php';

cs_require('gestionar');
$id  = (int)($_POST['id'] ?? 0);
$tpl = cs_fetch('cs_communication_templates', $id);
if (!$tpl) return ['ok' => false, 'msg' => 'Plantilla no encontrada.', 'type' => 'error'];

$vars    = cs_tpl_sample_vars();
$subject = cs_render_template((string)($tpl['subject'] ?: $tpl['name']), $vars);
$body    = cs_render_template((string)$tpl['body'], $vars);

$recipient = (string)($_SESSION['user_email'] ?? 'prueba@correduria.local');
$pdo->prepare('INSERT INTO cs_automation_log (rule_id, template_id, recipient, client_id, subject, status) VALUES (?,?,?,?,?,?)')
    ->execute([null, $id, $recipient, null, $subject, 'test']);
cs_audit('comunicaciones', $id, 'probar', 'template', null, $tpl['name']);

return ['ok' => true, 'id' => $id, 'subject' => $subject, 'body' => $body,
        'msg' => 'Prueba enviada · Asunto: «' . $subject . '»'];
