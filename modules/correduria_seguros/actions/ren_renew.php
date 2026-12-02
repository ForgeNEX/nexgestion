<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_renovaciones.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * RENOVACIONES · renovar: extiende la póliza +1 año desde su vencimiento
 * actual, aplica la prima nueva negociada (premium_annual + cuota según
 * frecuencia), recalcula la comisión del periodo (hook MOD-07), cierra la
 * gestión como renovada (renewed_at) y notifica. Audita póliza y gestión.
 * POST id [+ new_premium de última hora]. Flash-array.
 */
require_once __DIR__ . '/../includes/mod_renovaciones.php';

cs_require('gestionar');
$id  = (int)($_POST['id'] ?? 0);
$ren = cs_fetch('cs_renovaciones', $id);
if (!$ren) return ['ok' => false, 'msg' => 'Gestión de renovación no encontrada.', 'type' => 'error'];
if (!in_array($ren['status'], cs_ren_alive_states(), true)) {
    $label = cs_renewal_statuses()[$ren['status']]['label'] ?? $ren['status'];
    return ['ok' => false, 'msg' => 'La gestión ya está cerrada («' . $label . '»).', 'type' => 'error'];
}
$pol = cs_fetch('cs_polizas', (int)$ren['policy_id']);
if (!$pol) return ['ok' => false, 'msg' => 'La póliza vinculada no existe o está en la papelera: no se puede renovar.', 'type' => 'error'];

// Prima nueva: la negociada en la gestión, o la que llegue en el POST
$newPremium = $ren['new_premium'] !== null ? (float)$ren['new_premium'] : null;
if (trim((string)($_POST['new_premium'] ?? '')) !== '') {
    $np = cs_dec($_POST['new_premium']);
    if ($np === null || $np < 0) return ['ok' => false, 'msg' => 'La prima nueva no es válida.', 'type' => 'error'];
    $newPremium = $np;
}

// ── Extender la póliza: end_date +1 año desde su vencimiento actual ──────────
$base   = $pol['end_date'] ?: ($ren['expiry_date'] ?: date('Y-m-d'));
$newEnd = date('Y-m-d', strtotime($base . ' +1 year'));

$afterPol = ['end_date' => $newEnd, 'status' => 'activa'];
if ($newPremium !== null) {
    $afterPol['premium_annual'] = $newPremium;
    $div = (int)(cs_frequencies()[$pol['payment_frequency']]['div'] ?? 1);
    $afterPol['premium_amount'] = round($newPremium / max(1, $div), 2);
}
$set = implode(', ', array_map(fn($k) => "$k = ?", array_keys($afterPol)));
$pdo->prepare("UPDATE cs_polizas SET {$set}, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
    ->execute([...array_values($afterPol), (int)$pol['id']]);
cs_audit_diff('polizas', (int)$pol['id'], $pol, $afterPol, array_fill_keys(array_keys($afterPol), true));

// Hook MOD-07: comisión del periodo actual con la prima renovada
cs_commission_calculate((int)$pol['id']);

// ── Cerrar la gestión como renovada ──────────────────────────────────────────
$afterRen = ['status' => 'renovado', 'renewed_at' => date('Y-m-d H:i:s')];
if ($newPremium !== null) $afterRen['new_premium'] = $newPremium;
$set = implode(', ', array_map(fn($k) => "$k = ?", array_keys($afterRen)));
$pdo->prepare("UPDATE cs_renovaciones SET {$set}, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
    ->execute([...array_values($afterRen), $id]);
cs_audit_diff('renovaciones', $id, $ren, $afterRen, array_fill_keys(array_keys($afterRen), true));

cs_notify(1, 'renovacion', 'Póliza ' . $pol['policy_number'] . ' renovada',
    ($ren['client_name_cache'] ?: '') . ' · nuevo vencimiento ' . cs_date_es($newEnd)
    . ($newPremium !== null ? ' · prima ' . cs_money($newPremium) : ''),
    'router.php?view=correduria_poliza_detalle&id=' . (int)$pol['id']);

return ['ok' => true, 'id' => $id, 'id_poliza' => (int)$pol['id'],
        'msg' => 'Póliza ' . $pol['policy_number'] . ' renovada hasta el ' . cs_date_es($newEnd)
               . ($newPremium !== null ? ' con prima ' . cs_money($newPremium) : '') . '. Comisión recalculada.'];
