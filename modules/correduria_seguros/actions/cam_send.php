<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_campanas.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * CAMPAÑAS · enviar ahora (envío SIMULADO, misma base que cs_job_campaign_sender).
 * POST id. Campaña en borrador/programada/pausada → status 'enviada' + sent_at;
 * si no hay snapshot de destinatarios lo genera desde el segmento; los
 * pendientes pasan a 'enviado' y se simulan métricas plausibles (aperturas,
 * clicks, rebotes, bajas) con timestamps; actualiza los contadores de la
 * campaña, notifica (cs_notify) y audita. Devuelve flash {ok,msg,id}.
 * NOTA: cam_save lo incluye para el modo «enviar ahora» — misma lógica exacta.
 */
require_once __DIR__ . '/../includes/mod_campanas.php';

cs_require('editar');
$id = (int)($_POST['id'] ?? 0);
$cam = cs_fetch('cs_campaigns', $id);
if (!$cam) return ['ok' => false, 'msg' => 'Campaña no encontrada.', 'type' => 'error'];

if (!in_array($cam['status'], ['borrador', 'programada', 'pausada'], true)) {
    return ['ok' => false, 'msg' => 'Solo se pueden enviar campañas en borrador, programadas o pausadas.', 'type' => 'error'];
}

// Snapshot de destinatarios: usa el existente (programada) o créalo del segmento
$stp = $pdo->prepare("SELECT COUNT(*) FROM cs_campaign_recipients WHERE campaign_id = ? AND status = 'pendiente'");
$stp->execute([$id]);
if ((int)$stp->fetchColumn() === 0) {
    $segFilters = json_decode((string)$cam['segment_filters'], true) ?: [];
    $resolved = cs_cam_resolve_segment($pdo, (string)$cam['segment_type'], $segFilters, (string)$cam['type'] === 'email');
    if (!$resolved) return ['ok' => false, 'msg' => 'El segmento no incluye ningún destinatario: revisa la campaña.', 'type' => 'error'];
    $pdo->prepare('DELETE FROM cs_campaign_recipients WHERE campaign_id = ?')->execute([$id]);
    $ins = $pdo->prepare("INSERT INTO cs_campaign_recipients (campaign_id, client_id, email, status) VALUES (?,?,?,'pendiente')");
    foreach ($resolved as $r) $ins->execute([$id, $r['id'], $r['email']]);
}

$now = date('Y-m-d H:i:s');

// Misma base que el job: campaña → enviada + sent_at; pendientes → enviado
$pdo->prepare("UPDATE cs_campaigns SET status = 'enviada', sent_at = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$now, $id]);
$pdo->prepare("UPDATE cs_campaign_recipients SET status = 'enviado', sent_at = ? WHERE campaign_id = ? AND status = 'pendiente'")
    ->execute([$now, $id]);

// Métricas simuladas plausibles sobre los enviados (~4% rebote · ~2% baja ·
// ~18% click · ~35% apertura sin click · resto solo enviado)
$upd = $pdo->prepare('UPDATE cs_campaign_recipients SET status = ?, opened_at = ?, clicked_at = ? WHERE id = ?');
foreach ($pdo->query('SELECT id FROM cs_campaign_recipients WHERE campaign_id = ' . $id . " AND status = 'enviado'")->fetchAll() as $r) {
    $dice = mt_rand(1, 100);
    if ($dice <= 4)      $upd->execute(['rebotado', null, null, (int)$r['id']]);
    elseif ($dice <= 6)  $upd->execute(['desuscrito', $now, null, (int)$r['id']]);
    elseif ($dice <= 24) $upd->execute(['click', $now, $now, (int)$r['id']]);
    elseif ($dice <= 59) $upd->execute(['abierto', $now, null, (int)$r['id']]);
    // resto: se queda en 'enviado'
}

// Contadores agregados de la campaña
$agg = $pdo->prepare("SELECT COUNT(*) AS total,
        SUM(CASE WHEN opened_at IS NOT NULL THEN 1 ELSE 0 END) AS opened,
        SUM(CASE WHEN clicked_at IS NOT NULL THEN 1 ELSE 0 END) AS clicked,
        SUM(CASE WHEN status = 'rebotado' THEN 1 ELSE 0 END) AS bounced
        FROM cs_campaign_recipients WHERE campaign_id = ?");
$agg->execute([$id]);
$m = $agg->fetch();
$pdo->prepare('UPDATE cs_campaigns SET recipient_count = ?, opened_count = ?, clicked_count = ?, bounced_count = ? WHERE id = ?')
    ->execute([(int)$m['total'], (int)$m['opened'], (int)$m['clicked'], (int)$m['bounced'], $id]);

cs_audit('campanas', $id, 'cambiar_estado', 'status', $cam['status'], 'enviada');
cs_notify(1, 'campana', 'Campaña enviada: ' . $cam['name'],
    (int)$m['total'] . ' destinatarios', 'router.php?view=correduria_campana_detalle&id=' . $id);

return ['ok' => true, 'id' => $id,
        'msg' => 'Campaña «' . $cam['name'] . '» enviada a ' . (int)$m['total'] . ' destinatarios (envío simulado).'];
