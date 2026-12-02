<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_renovaciones.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * RENOVACIONES · cerrar la gestión sin renovar.
 * POST id + outcome (no_renovado|cancelado) + reason (cs_cancel_reasons,
 * obligatorio) + notes + cancel_policy=1 (opcional: la póliza pasa también a
 * «Cancelada» con el motivo). Fija cancelled_at, anota el motivo en
 * renewal_notes, audita gestión (y póliza si aplica) y notifica. Flash-array.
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

$outcome = (string)($_POST['outcome'] ?? 'no_renovado');
if (!in_array($outcome, ['no_renovado', 'cancelado'], true)) {
    return ['ok' => false, 'msg' => 'Resultado de cierre no válido.', 'type' => 'error'];
}
$reason = (string)($_POST['reason'] ?? ($_POST['cancel_reason'] ?? ''));
if (!isset(cs_cancel_reasons()[$reason])) {
    return ['ok' => false, 'msg' => 'Selecciona el motivo del cierre.', 'type' => 'error'];
}
$notes        = trim((string)($_POST['notes'] ?? ''));
$cancelPolicy = (string)($_POST['cancel_policy'] ?? '') === '1';
$reasonLabel  = cs_cancel_reasons()[$reason];
$outLabel     = cs_renewal_statuses()[$outcome]['label'];
$closeNote    = 'Cierre «' . $outLabel . '» · motivo: ' . $reasonLabel . ($notes !== '' ? ' — ' . $notes : '');

// ── Cerrar la gestión ────────────────────────────────────────────────────────
$afterRen = [
    'status'        => $outcome,
    'cancelled_at'  => date('Y-m-d H:i:s'),
    'renewal_notes' => trim(($ren['renewal_notes'] ? $ren['renewal_notes'] . "\n" : '') . $closeNote),
];
$set = implode(', ', array_map(fn($k) => "$k = ?", array_keys($afterRen)));
$pdo->prepare("UPDATE cs_renovaciones SET {$set}, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
    ->execute([...array_values($afterRen), $id]);
cs_audit_diff('renovaciones', $id, $ren, $afterRen, array_fill_keys(array_keys($afterRen), true));

// ── Opcional: cancelar también la póliza ─────────────────────────────────────
$polMsg = '';
if ($cancelPolicy) {
    $pol = cs_fetch('cs_polizas', (int)$ren['policy_id']);
    if ($pol && $pol['status'] !== 'cancelada') {
        $afterPol = [
            'status' => 'cancelada',
            'notes'  => trim(($pol['notes'] ? $pol['notes'] . "\n" : '') . 'Cancelada al cerrar la renovación. Motivo: ' . $reasonLabel . ($notes !== '' ? ' — ' . $notes : '')),
        ];
        $set = implode(', ', array_map(fn($k) => "$k = ?", array_keys($afterPol)));
        $pdo->prepare("UPDATE cs_polizas SET {$set}, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
            ->execute([...array_values($afterPol), (int)$pol['id']]);
        cs_audit_diff('polizas', (int)$pol['id'], $pol, $afterPol, array_fill_keys(array_keys($afterPol), true));
        $polMsg = ' La póliza ' . $pol['policy_number'] . ' pasa a «Cancelada».';
    } elseif ($pol) {
        $polMsg = ' La póliza ya estaba cancelada.';
    } else {
        $polMsg = ' La póliza vinculada no existe o está en la papelera: no se ha tocado.';
    }
}

cs_notify(1, 'renovacion', 'Renovación de ' . $ren['policy_number_cache'] . ' cerrada sin renovar',
    ($ren['client_name_cache'] ?: '') . ' · ' . $outLabel . ' · ' . $reasonLabel . ($cancelPolicy ? ' · póliza cancelada' : ''),
    'router.php?view=correduria_renovaciones&id=' . $id);

return ['ok' => true, 'id' => $id,
        'msg' => 'Gestión de ' . $ren['policy_number_cache'] . ' cerrada como «' . $outLabel . '» (motivo: ' . $reasonLabel . ').' . $polMsg];
