<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_siniestros.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * SINIESTROS · cambio de estado del expediente.
 * POST id + status + note (opcional). Si el nuevo estado es resuelto exige
 * resolution_notes + settled_amount; si es denegado exige resolution_notes.
 * Genera la gestión del timeline ('resolucion' al cerrar, 'estado_cambio'
 * en el resto), fija settled_at y dispara claim_resolved (MOD-10).
 */
require_once __DIR__ . '/../includes/mod_siniestros.php';

cs_require('editar');
$id  = (int)($_POST['id'] ?? 0);
$sin = cs_fetch('cs_siniestros', $id);
if (!$sin) return ['ok' => false, 'msg' => 'Siniestro no encontrado.', 'type' => 'error'];

$status = (string)($_POST['status'] ?? '');
if (!isset(cs_claim_statuses()[$status])) return ['ok' => false, 'msg' => 'Estado no válido.', 'type' => 'error'];
if ($status === $sin['status']) return ['ok' => false, 'msg' => 'El siniestro ya está en «' . cs_claim_statuses()[$status]['label'] . '».', 'type' => 'error'];

$note    = trim((string)($_POST['note'] ?? ''));
$resNotes = trim((string)($_POST['resolution_notes'] ?? ''));
$settled  = cs_dec($_POST['settled_amount'] ?? '');
$isClosing = in_array($status, ['resuelto', 'denegado'], true);

$errors = [];
if ($isClosing && $resNotes === '') $errors['resolution_notes'] = 'Las notas de resolución son obligatorias al ' . ($status === 'resuelto' ? 'resolver' : 'denegar') . '.';
if ($status === 'resuelto') {
    if (trim((string)($_POST['settled_amount'] ?? '')) === '') $errors['settled_amount'] = 'Indica el importe indemnizado.';
    elseif ($settled === null || $settled < 0) $errors['settled_amount'] = 'Importe indemnizado no válido.';
}
if ($errors) {
    return ['ok' => false, 'errors' => $errors, 'old' => $_POST,
            'msg' => 'Revisa los campos del cambio de estado.', 'type' => 'error'];
}

$after = ['status' => $status];
if ($status === 'resuelto') {
    $after['settled_amount']   = $settled;
    $after['settled_at']       = date('Y-m-d H:i:s');
    $after['resolution_notes'] = $resNotes;
} elseif ($status === 'denegado') {
    $after['settled_at']       = date('Y-m-d H:i:s');
    $after['resolution_notes'] = $resNotes;
} elseif (in_array($sin['status'], ['resuelto', 'denegado'], true)) {
    // reapertura: limpiar el cierre anterior
    $after['settled_at'] = null;
}

$set = implode(', ', array_map(fn($k) => "$k = ?", array_keys($after)));
$pdo->prepare("UPDATE cs_siniestros SET {$set}, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
    ->execute([...array_values($after), $id]);
cs_audit_diff('siniestros', $id, $sin, $after, array_fill_keys(array_keys($after), true));

// Gestión del timeline
$oldLabel = cs_claim_statuses()[$sin['status']]['label'] ?? $sin['status'];
$newLabel = cs_claim_statuses()[$status]['label'];
if ($status === 'resuelto') {
    $desc = 'Siniestro resuelto. Indemnización: ' . cs_money($settled) . '. ' . $resNotes;
} elseif ($status === 'denegado') {
    $desc = 'Siniestro denegado por la compañía. ' . $resNotes;
} else {
    $desc = 'Estado cambiado de «' . $oldLabel . '» a «' . $newLabel . '».' . ($note !== '' ? ' ' . $note : '');
}
if ($note !== '' && $isClosing) $desc .= ' ' . $note;
cs_sin_gestion($id, $isClosing ? 'resolucion' : 'estado_cambio', $desc);

if ($isClosing) {
    cs_notify(1, 'siniestro', 'Siniestro ' . $sin['claim_number'] . ' ' . strtolower($newLabel),
        (string)$sin['client_name_cache'] . ($status === 'resuelto' ? ' · indemnización ' . cs_money($settled) : ''),
        'router.php?view=correduria_siniestro_detalle&id=' . $id);
    if ($status === 'resuelto' && !empty($sin['client_id'])) {
        // Automatización "Siniestro resuelto" (MOD-10)
        cs_send_template('claim_resolved', (int)$sin['client_id'], [
            'claim_number' => (string)$sin['claim_number'], 'policy_number' => (string)$sin['policy_number_cache'],
        ]);
    }
}

return ['ok' => true, 'id' => $id, 'msg' => 'Siniestro ' . $sin['claim_number'] . ' → «' . $newLabel . '».'];
