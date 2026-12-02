<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_siniestro_form.crear', 'correduria_siniestro_form.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * SINIESTROS · crear/editar parte.
 * POST id=0|N + campos. Éxito HTMX → HX-Redirect al detalle (+saved=1).
 * Éxito fetch → {ok:true,id}. Error → {ok:false,errors,old} y siniestro_form
 * repinta con errores inline (patrón cli_save).
 * Al crear: claim_number SIN-YYYY-NNNN, status abierto, gestión inicial,
 * notificación al agente y automatización claim_opened (MOD-10).
 */
require_once __DIR__ . '/../includes/mod_siniestros.php';

$id = (int)($_POST['id'] ?? 0);
cs_require($id > 0 ? 'editar' : 'crear');

$in = fn(string $k) => trim((string)($_POST[$k] ?? ''));
$errors = [];

$before = null;
if ($id > 0) {
    $before = cs_fetch('cs_siniestros', $id);
    if (!$before) return ['ok' => false, 'msg' => 'Siniestro no encontrado.', 'type' => 'error'];
}

// ── Póliza (obligatoria: el siniestro cuelga siempre de una póliza) ──────────
$policyId = (int)($_POST['policy_id'] ?? 0);
$pol = $policyId > 0 ? cs_fetch('cs_polizas', $policyId, true) : null;
if (!$pol) $errors['policy_id'] = 'Selecciona la póliza afectada.';

// ── Fecha de ocurrencia: obligatoria, no futura y dentro de la vigencia ──────
$incident = $in('incident_date');
if ($incident === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $incident) || !strtotime($incident)) {
    $errors['incident_date'] = 'La fecha de ocurrencia es obligatoria.';
} elseif ($incident > date('Y-m-d')) {
    $errors['incident_date'] = 'La fecha de ocurrencia no puede ser futura.';
} elseif ($pol) {
    if (!empty($pol['start_date']) && $incident < $pol['start_date']) {
        $errors['incident_date'] = 'La fecha es anterior al inicio de vigencia de la póliza (' . cs_date_es($pol['start_date']) . ').';
    } elseif (!empty($pol['end_date']) && $incident > $pol['end_date']) {
        $errors['incident_date'] = 'La fecha es posterior al fin de vigencia de la póliza (' . cs_date_es($pol['end_date']) . ').';
    }
}

$description = $in('description');
if ($description === '') $errors['description'] = 'Describe qué ha ocurrido.';

$priority = $in('priority');
if (!isset(cs_priorities()[$priority])) $priority = 'media';

$estimated = cs_dec($_POST['estimated_amount'] ?? '');
if ($in('estimated_amount') !== '' && $estimated === null) $errors['estimated_amount'] = 'Importe no válido. Usa formato 1.234,56.';
elseif ($estimated !== null && $estimated < 0) $errors['estimated_amount'] = 'El importe no puede ser negativo.';

if ($errors) {
    return ['ok' => false, 'errors' => $errors, 'old' => $_POST,
            'msg' => 'Revisa los campos marcados: hay ' . count($errors) . ' error(es).', 'type' => 'error'];
}

$data = [
    'policy_id'            => (int)$pol['id'],
    'client_id'            => $pol['client_id'] !== null ? (int)$pol['client_id'] : null,
    'client_name_cache'    => $pol['client_name_cache'],
    'policy_number_cache'  => $pol['policy_number'],
    'company_name_cache'   => $pol['company_name_cache'],
    'agent_id'             => $pol['agent_id'] !== null ? (int)$pol['agent_id'] : null,
    'type'                 => (string)$pol['insurance_type'],
    'incident_date'        => $incident,
    'description'          => $description,
    'location'             => $in('location') ?: null,
    'priority'             => $priority,
    'estimated_amount'     => $estimated,
    'company_claim_number' => $in('company_claim_number') ?: null,
];

if ($id > 0) {
    $set = implode(', ', array_map(fn($k) => "$k = ?", array_keys($data)));
    $pdo->prepare("UPDATE cs_siniestros SET {$set}, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
        ->execute([...array_values($data), $id]);
    cs_audit_diff('siniestros', $id, $before, $data, array_fill_keys(array_keys($data), true));
    if ((int)$before['policy_id'] !== (int)$pol['id']) {
        cs_sin_gestion($id, 'nota', 'Siniestro reasignado a la póliza ' . $pol['policy_number'] . '.');
    }
    $newId = $id;
    $msg = 'Siniestro ' . $before['claim_number'] . ' actualizado correctamente.';
} else {
    $data = [
        'claim_number' => cs_number('SIN', 'cs_siniestros', 'claim_number'),
        'report_date'  => date('Y-m-d'),
        'status'       => 'abierto',
        'origin'       => 'manual',
    ] + $data;
    $cols = implode(', ', array_keys($data));
    $ph   = implode(', ', array_fill(0, count($data), '?'));
    $pdo->prepare("INSERT INTO cs_siniestros ({$cols}) VALUES ({$ph})")->execute(array_values($data));
    $newId = (int)$pdo->lastInsertId();

    cs_audit('siniestros', $newId, 'crear', null, null, $data['claim_number']);
    cs_sin_gestion($newId, 'nota', 'Siniestro registrado. Apertura del expediente sobre la póliza ' . $pol['policy_number'] . '.');
    cs_notify(1, 'siniestro', 'Nuevo siniestro ' . $data['claim_number'],
        cs_type_label($data['type']) . ' · ' . (string)$data['client_name_cache'] . ' · póliza ' . $pol['policy_number'],
        'router.php?view=correduria_siniestro_detalle&id=' . $newId);
    // Automatización "Siniestro abierto" (MOD-10)
    if (!empty($data['client_id'])) {
        cs_send_template('claim_opened', (int)$data['client_id'], [
            'claim_number' => $data['claim_number'], 'policy_number' => (string)$pol['policy_number'],
        ]);
    }
    $msg = 'Siniestro ' . $data['claim_number'] . ' registrado correctamente.';
}

if (!empty($_SERVER['HTTP_HX_REQUEST'])) {
    header('HX-Redirect: router.php?view=correduria_siniestro_detalle&id=' . $newId . '&saved=1');
    return; // body vacío: HTMX navega al detalle
}
return ['ok' => true, 'id' => $newId, 'msg' => $msg];
