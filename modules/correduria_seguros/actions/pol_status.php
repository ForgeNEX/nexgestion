<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_polizas.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * PÓLIZAS · cambio de estado.
 * POST id + status [+ cancel_reason cuando status=cancelada].
 * Cancelada exige motivo (cs_cancel_reasons), lo audita y cierra las gestiones
 * de renovación vivas. Vuelta a activa/pendiente recalcula la comisión (MOD-07).
 * Devuelve flash {ok,msg}.
 */
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/mod_polizas.php';

cs_require('editar');
$id = (int)($_POST['id'] ?? 0);
$p = cs_fetch('cs_polizas', $id);
if (!$p) return ['ok' => false, 'msg' => 'Póliza no encontrada.', 'type' => 'error'];

$status = (string)($_POST['status'] ?? '');
if (!isset(cs_policy_statuses()[$status])) return ['ok' => false, 'msg' => 'Estado no válido.', 'type' => 'error'];
if ($status === $p['status']) {
    return ['ok' => false, 'msg' => 'La póliza ya está en «' . cs_policy_statuses()[$status]['label'] . '».', 'type' => 'error'];
}

$cancelReason = (string)($_POST['cancel_reason'] ?? '');
if ($status === 'cancelada' && !isset(cs_cancel_reasons()[$cancelReason])) {
    return ['ok' => false, 'msg' => 'Indica el motivo de cancelación de la póliza.', 'type' => 'error'];
}

$pdo->prepare("UPDATE cs_polizas SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$status, $id]);
cs_audit('polizas', $id, 'cambiar_estado', 'status', $p['status'], $status);

if ($status === 'cancelada') {
    cs_audit('polizas', $id, 'cambiar_estado', 'cancel_reason', null, cs_cancel_reasons()[$cancelReason]);
    // cerrar gestiones de renovación vivas con fecha de cancelación
    $pdo->prepare("UPDATE cs_renovaciones SET status = 'cancelado', cancelled_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP
                   WHERE policy_id = ? AND status IN ('pendiente','contactado','en_negociacion')")->execute([$id]);
    cs_notify(1, 'poliza', 'Póliza cancelada: ' . $p['policy_number'],
        (string)$p['client_name_cache'] . ' · motivo: ' . cs_cancel_reasons()[$cancelReason],
        'router.php?view=correduria_poliza_detalle&id=' . $id);
}

// Hook MOD-07: al reactivar/poner pendiente vuelve a generar la comisión del periodo
if (in_array($status, ['activa', 'pendiente'], true)) cs_commission_calculate($id);

return ['ok' => true, 'id' => $id,
        'msg' => 'Póliza ' . $p['policy_number'] . ' → «' . cs_policy_statuses()[$status]['label'] . '».'];
