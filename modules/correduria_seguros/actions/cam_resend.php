<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_campanas.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * CAMPAÑAS · reenviar a no abiertos.
 * POST id (campaña enviada). Crea una NUEVA campaña en borrador con segmento
 * manual dirigido a los destinatarios con status 'enviado' (recibieron pero no
 * abrieron; excluye rebotados, desuscritos y abiertos). Devuelve {ok,id,msg}:
 * el JS navega al editor para revisarla antes de enviarla.
 */
require_once __DIR__ . '/../includes/mod_campanas.php';

cs_require('editar');
$id = (int)($_POST['id'] ?? 0);
$cam = cs_fetch('cs_campaigns', $id);
if (!$cam) return ['ok' => false, 'msg' => 'Campaña no encontrada.', 'type' => 'error'];

if ($cam['status'] !== 'enviada') {
    return ['ok' => false, 'msg' => 'Solo se puede reenviar una campaña ya enviada.', 'type' => 'error'];
}

$st = $pdo->prepare("SELECT DISTINCT client_id FROM cs_campaign_recipients
                     WHERE campaign_id = ? AND status = 'enviado' AND client_id IS NOT NULL");
$st->execute([$id]);
$clientIds = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
if (!$clientIds) return ['ok' => false, 'msg' => 'No hay destinatarios sin abrir: nada que reenviar.', 'type' => 'error'];

// El resolutor aplica los mismos filtros que tendrá el envío (email, no borrados…)
$filters  = ['client_ids' => $clientIds];
$resolved = cs_cam_resolve_segment($pdo, 'manual', $filters, (string)$cam['type'] === 'email');
if (!$resolved) return ['ok' => false, 'msg' => 'Los destinatarios sin abrir ya no son contactables (baja o sin email).', 'type' => 'error'];

$name    = 'Reenvío: ' . $cam['name'];
$subject = $cam['subject'] ? 'Recordatorio: ' . $cam['subject'] : null;
$pdo->prepare("INSERT INTO cs_campaigns (name, type, status, subject, body, segment_type, segment_filters, recipient_count, created_by)
               VALUES (?,?,'borrador',?,?,'manual',?,?,?)")
    ->execute([$name, $cam['type'], $subject, $cam['body'],
               json_encode($filters, JSON_UNESCAPED_UNICODE), count($resolved),
               (int)($_SESSION['user_id'] ?? 1)]);
$newId = (int)$pdo->lastInsertId();

cs_audit('campanas', $newId, 'crear', null, null, $name . ' — reenvío de #' . $id . ' a ' . count($resolved) . ' no abiertos');
cs_notify(1, 'campana', 'Reenvío preparado: ' . $cam['name'],
    count($resolved) . ' destinatarios que no abrieron', 'router.php?view=correduria_campana_form&id=' . $newId);

return ['ok' => true, 'id' => $newId,
        'msg' => 'Reenvío creado como borrador dirigido a ' . count($resolved) . ' destinatarios que no abrieron.'];
