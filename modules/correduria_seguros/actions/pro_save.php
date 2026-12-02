<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_prospectos.crear'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * PROSPECTOS · crear/editar (slide-over → csPost JSON).
 * POST id=0|N + who(persona|empresa), first_name/last_name | company_name,
 * email, phone, origin, insurance_type, estimated_premium, expected_close_date,
 * agent_id, stage (solo etapas vivas; ausente = conservar la actual), notes.
 * Modo rápido: quick=1 + id → solo actualiza expected_close_date (próxima acción).
 * Éxito → {ok:true,id,msg} (el modal cierra y recarga la región).
 * Error  → {ok:false,errors,old,msg} (el toast muestra el detalle).
 * Al crear: lead_number LEAD-YYYY-NNNN + score recalculado + audit + notify.
 */
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/mod_prospectos.php';

$id = (int)($_POST['id'] ?? 0);
cs_require($id > 0 ? 'editar' : 'crear');

$in = fn(string $k) => trim((string)($_POST[$k] ?? ''));

// ── Modo rápido: próxima acción editable desde la ficha ──────────────────────
if ($id > 0 && isset($_POST['quick'])) {
    $before = cs_fetch('cs_prospectos', $id);
    if (!$before) return ['ok' => false, 'msg' => 'Prospecto no encontrado.', 'type' => 'error'];
    $date = $in('expected_close_date') ?: null;
    if ($date !== null && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return ['ok' => false, 'msg' => 'La fecha de próxima acción no es válida.', 'type' => 'error'];
    }
    $pdo->prepare("UPDATE cs_prospectos SET expected_close_date = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
        ->execute([$date, $id]);
    cs_audit_diff('prospectos', $id, $before, ['expected_close_date' => $date], ['expected_close_date' => true]);
    return ['ok' => true, 'id' => $id, 'msg' => 'Próxima acción actualizada.'];
}

$errors = [];

// ── Identidad: particular o empresa ──────────────────────────────────────────
$first = $in('first_name'); $last = $in('last_name'); $company = $in('company_name');
$who = $in('who');
if (!in_array($who, ['persona', 'empresa'], true)) {
    $who = ($company !== '' && $first === '') ? 'empresa' : 'persona';
}
if ($who === 'empresa') {
    if ($company === '') $errors['company_name'] = 'La razón social es obligatoria.';
    $first = null; $last = null;
} else {
    if ($first === '') $errors['first_name'] = 'El nombre es obligatorio.';
    $company = null;
}

$email = $in('email');
if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors['email'] = 'El email no tiene un formato válido.';

$phone = $in('phone');
if ($phone !== '' && !preg_match('/^[+\d][\d\s\-()]{6,15}$/', $phone)) $errors['phone'] = 'El teléfono no es válido.';

$origin = $in('origin');
if (!isset(cs_prospect_origins()[$origin])) $origin = 'web';

$type = $in('insurance_type');
if (!isset(cs_insurance_types()[$type])) $type = null;

$premium = null;
if ($in('estimated_premium') !== '') {
    $premium = cs_dec($_POST['estimated_premium']);
    if ($premium === null || $premium < 0) $errors['estimated_premium'] = 'La prima estimada no es un importe válido.';
}

$close = $in('expected_close_date') ?: null;
if ($close !== null && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $close)) $errors['expected_close_date'] = 'La fecha de próxima acción no es válida.';

$agentId = (int)($_POST['agent_id'] ?? 0);
if ($agentId > 0 && !cs_fetch('cs_agents', $agentId, true)) $errors['agent_id'] = 'El agente seleccionado no existe.';

$stages = cs_prospect_stages();
$stage = $in('stage');
$stageProvided = $stage !== '' && isset($stages[$stage]);

if ($errors) {
    return ['ok' => false, 'errors' => $errors, 'old' => $_POST,
            'msg' => implode(' ', array_values($errors)), 'type' => 'error'];
}

$data = [
    'first_name' => $first ?: null, 'last_name' => $last ?: null, 'company_name' => $company ?: null,
    'email' => $email ?: null, 'phone' => $phone ?: null, 'origin' => $origin,
    'insurance_type' => $type, 'estimated_premium' => $premium,
    'agent_id' => $agentId ?: null, 'expected_close_date' => $close,
    'notes' => $in('notes') ?: null,
];

if ($id > 0) {
    // ── Edición ──────────────────────────────────────────────────────────────
    $before = cs_fetch('cs_prospectos', $id);
    if (!$before) return ['ok' => false, 'msg' => 'Prospecto no encontrado.', 'type' => 'error'];
    $isFinal = in_array($before['stage'], ['ganado', 'perdido'], true);
    if ($stageProvided && !$isFinal && $stage !== $before['stage'] && !in_array($stage, ['ganado', 'perdido'], true)) {
        // Ganado/perdido van por pro_convert / pro_lose, nunca por el formulario
        $data['stage']            = $stage;
        $data['probability']      = (int)$stages[$stage]['prob'];
        $data['stage_changed_at'] = date('Y-m-d H:i:s');
    }
    $data['score'] = cs_lead_score(array_merge($before, $data));
    $set = implode(', ', array_map(fn($k) => "$k = ?", array_keys($data)));
    $pdo->prepare("UPDATE cs_prospectos SET {$set}, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
        ->execute([...array_values($data), $id]);
    cs_audit_diff('prospectos', $id, $before, $data, array_fill_keys(array_keys($data), true));
    return ['ok' => true, 'id' => $id, 'msg' => 'Prospecto «' . cs_pro_name($data) . '» actualizado.'];
}

// ── Alta ──────────────────────────────────────────────────────────────────────
if (!$stageProvided || in_array($stage, ['ganado', 'perdido'], true)) $stage = 'lead';
$data['lead_number']      = cs_number('LEAD', 'cs_prospectos', 'lead_number');
$data['stage']            = $stage;
$data['probability']      = (int)$stages[$stage]['prob'];
$data['stage_changed_at'] = date('Y-m-d H:i:s');
$data['score']            = cs_lead_score($data + ['created_at' => date('Y-m-d H:i:s'), 'first_contact_at' => null]);

$cols = implode(', ', array_keys($data));
$ph   = implode(', ', array_fill(0, count($data), '?'));
$pdo->prepare("INSERT INTO cs_prospectos ({$cols}) VALUES ({$ph})")->execute(array_values($data));
$newId = (int)$pdo->lastInsertId();

cs_audit('prospectos', $newId, 'crear', null, null, $data['lead_number']);
cs_notify(1, 'prospecto', 'Nuevo prospecto: ' . cs_pro_name($data),
    $data['lead_number'] . ' · Origen ' . cs_prospect_origins()[$origin]['label'],
    'router.php?view=correduria_prospecto_detalle&id=' . $newId);

return ['ok' => true, 'id' => $newId, 'msg' => 'Prospecto «' . cs_pro_name($data) . '» creado (' . $data['lead_number'] . ').'];
