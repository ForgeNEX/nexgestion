<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_comisiones.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** COMISIONES · marcar una comisión como pagada. */
require_once __DIR__ . '/../includes/helpers.php';

cs_require('gestionar');
if (cs_role() === 'lectura') return ['ok' => false, 'msg' => 'Sin permiso sobre comisiones.', 'type' => 'error'];

$id = (int)($_POST['id'] ?? 0);
$com = cs_fetch('cs_comisiones', $id);
if (!$com) return ['ok' => false, 'msg' => 'Comisión no encontrada.', 'type' => 'error'];
if (cs_role() === 'agente' && (int)$com['agent_id'] !== cs_agent_id()) {
    return ['ok' => false, 'msg' => 'Esta comisión no pertenece a tu cartera.', 'type' => 'error'];
}
if ($com['status'] === 'pagada') return ['ok' => false, 'msg' => 'La comisión ya estaba pagada.', 'type' => 'error'];

$pdo->prepare("UPDATE cs_comisiones SET status = 'pagada', paid_at = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
    ->execute([date('Y-m-d'), $id]);
cs_audit('comisiones', $id, 'cambiar_estado', 'status', $com['status'], 'pagada');

return ['ok' => true, 'msg' => 'Comisión de ' . ($com['policy_number_cache'] ?? '#' . $id) . ' marcada como pagada (' . cs_money($com['commission_amount']) . ').'];
