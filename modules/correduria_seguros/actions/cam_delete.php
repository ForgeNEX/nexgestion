<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_campanas.eliminar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * CAMPAÑAS · eliminar borrador.
 * POST id. Solo campañas en estado 'borrador' (las demás forman parte del
 * histórico de envíos). cs_campaigns no tiene deleted_at → borrado físico
 * de la campaña y de sus destinatarios preparados. Audita. Flash {ok,msg}.
 */
require_once __DIR__ . '/../includes/helpers.php';

cs_require('eliminar');
$id = (int)($_POST['id'] ?? 0);
$cam = cs_fetch('cs_campaigns', $id);
if (!$cam) return ['ok' => false, 'msg' => 'Campaña no encontrada.', 'type' => 'error'];

if ($cam['status'] !== 'borrador') {
    return ['ok' => false, 'msg' => 'Solo se pueden eliminar campañas en borrador. Pausa o cancela las demás.', 'type' => 'error'];
}

$pdo->prepare('DELETE FROM cs_campaign_recipients WHERE campaign_id = ?')->execute([$id]);
$pdo->prepare('DELETE FROM cs_campaigns WHERE id = ?')->execute([$id]);
cs_audit('campanas', $id, 'eliminar', null, $cam['name'], null);

return ['ok' => true, 'msg' => 'Borrador «' . $cam['name'] . '» eliminado definitivamente.'];
