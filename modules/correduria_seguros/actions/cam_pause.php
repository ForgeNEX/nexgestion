<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_campanas.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * CAMPAÑAS · pausar/reanudar (toggle).
 * POST id. programada|enviando → pausada · pausada → programada (si no tenía
 * fecha, se reprograma para ahora y el job la procesará). Audita el cambio.
 * Devuelve flash {ok,msg,status}.
 */
require_once __DIR__ . '/../includes/helpers.php';

cs_require('editar');
$id = (int)($_POST['id'] ?? 0);
$cam = cs_fetch('cs_campaigns', $id);
if (!$cam) return ['ok' => false, 'msg' => 'Campaña no encontrada.', 'type' => 'error'];

if (in_array($cam['status'], ['programada', 'enviando'], true)) {
    $new = 'pausada';
    $pdo->prepare("UPDATE cs_campaigns SET status = 'pausada', updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$id]);
    $msg = 'Campaña «' . $cam['name'] . '» pausada: no se enviará hasta reanudarla.';
} elseif ($cam['status'] === 'pausada') {
    $new = 'programada';
    $sched = $cam['scheduled_at'] ?: date('Y-m-d H:i:s');
    $pdo->prepare("UPDATE cs_campaigns SET status = 'programada', scheduled_at = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
        ->execute([$sched, $id]);
    $msg = 'Campaña «' . $cam['name'] . '» reanudada: programada para ' . cs_datetime_es($sched) . '.';
} else {
    return ['ok' => false, 'msg' => 'Solo se pueden pausar campañas programadas o en envío (y reanudar las pausadas).', 'type' => 'error'];
}

cs_audit('campanas', $id, 'cambiar_estado', 'status', $cam['status'], $new);

return ['ok' => true, 'id' => $id, 'status' => $new, 'msg' => $msg];
