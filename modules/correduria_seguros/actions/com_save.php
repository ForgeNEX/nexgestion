<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_comisiones.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** COMISIONES · edición manual de una comisión (importe, %, nota, estado). */
require_once __DIR__ . '/../includes/helpers.php';

cs_require('gestionar');
if (cs_role() === 'lectura') return ['ok' => false, 'msg' => 'Sin permiso sobre comisiones.', 'type' => 'error'];

$id = (int)($_POST['id'] ?? 0);
$com = cs_fetch('cs_comisiones', $id);
if (!$com) return ['ok' => false, 'msg' => 'Comisión no encontrada.', 'type' => 'error'];
if (cs_role() === 'agente' && (int)$com['agent_id'] !== cs_agent_id()) {
    return ['ok' => false, 'msg' => 'Esta comisión no pertenece a tu cartera.', 'type' => 'error'];
}

$amount = cs_dec($_POST['commission_amount'] ?? '');
if ($amount === null || $amount < 0) return ['ok' => false, 'msg' => 'El importe de la comisión no es válido.', 'type' => 'error'];

$rate = cs_dec($_POST['commission_rate'] ?? '');
if ($rate !== null && ($rate < 0 || $rate > 100)) return ['ok' => false, 'msg' => 'El % de comisión debe estar entre 0 y 100.', 'type' => 'error'];

$status = (string)($_POST['status'] ?? $com['status']);
if (!isset(cs_commission_statuses()[$status])) $status = $com['status'];

$data = [
    'commission_amount' => $amount,
    'commission_rate'   => $rate,
    'notes'             => trim((string)($_POST['notes'] ?? '')) ?: null,
    'status'            => $status,
    'paid_at'           => $status === 'pagada' ? ($com['paid_at'] ?: date('Y-m-d')) : null,
];
$set = implode(', ', array_map(fn($k) => "$k = ?", array_keys($data)));
$pdo->prepare("UPDATE cs_comisiones SET {$set}, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
    ->execute([...array_values($data), $id]);
cs_audit_diff('comisiones', $id, $com, $data, array_fill_keys(array_keys($data), true));

return ['ok' => true, 'msg' => 'Comisión actualizada (' . cs_money($amount) . ').'];
