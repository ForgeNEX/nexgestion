<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_poliza_form.crear', 'correduria_poliza_form.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * PÓLIZAS · crear/editar (patrón cli_save).
 * POST id=0|N + campos de poliza_form.php. Éxito HTMX → HX-Redirect al detalle
 * (+saved=1). Error → {ok:false,errors,old} y el formulario repinta inline.
 * Coberturas = checkboxes coverages[] + campo libre coverages_extra → JSON.
 * Si se guarda como cancelada exige cancel_reason, lo audita y cierra las
 * gestiones de renovación vivas. Tras guardar recalcula la comisión (MOD-07).
 */
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/mod_polizas.php';

$id = (int)($_POST['id'] ?? 0);
cs_require($id > 0 ? 'editar' : 'crear');

$in = fn(string $k) => trim((string)($_POST[$k] ?? ''));
$errors = [];

$before = null;
if ($id > 0) {
    $before = cs_fetch('cs_polizas', $id);
    if (!$before) return ['ok' => false, 'msg' => 'Póliza no encontrada.', 'type' => 'error'];
}

// ── Tomador y asignación ─────────────────────────────────────────────────────
$clientId = (int)($_POST['client_id'] ?? 0);
if ($clientId <= 0) $errors['client_id'] = 'Selecciona el cliente tomador.';
elseif (!cs_fetch('cs_clients', $clientId, true)) $errors['client_id'] = 'El cliente seleccionado no existe.';

$companyId = (int)($_POST['company_id'] ?? 0);
if ($companyId <= 0) $errors['company_id'] = 'Selecciona la compañía aseguradora.';
elseif (!cs_fetch('cs_companies', $companyId, true)) $errors['company_id'] = 'La compañía seleccionada no existe.';

$agentId = (int)($_POST['agent_id'] ?? 0);
if ($agentId > 0 && !cs_fetch('cs_agents', $agentId, true)) $errors['agent_id'] = 'El agente seleccionado no existe.';

// ── Contrato ─────────────────────────────────────────────────────────────────
$type = $in('insurance_type');
if (!isset(cs_insurance_types()[$type])) $errors['insurance_type'] = 'Selecciona el tipo de seguro.';

$number = $in('policy_number');
if ($number === '') $errors['policy_number'] = 'El número de póliza es obligatorio.';
else {
    $st = $pdo->prepare('SELECT id FROM cs_polizas WHERE policy_number = ? AND id != ? AND deleted_at IS NULL');
    $st->execute([$number, $id]);
    if ($st->fetchColumn()) $errors['policy_number'] = 'Ya existe otra póliza con este número.';
}

$start = $in('start_date');
$end   = $in('end_date');
if ($start === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $start)) $errors['start_date'] = 'Indica la fecha de inicio.';
if ($end === ''   || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $end))   $errors['end_date']   = 'Indica la fecha de vencimiento.';
if (empty($errors['start_date']) && empty($errors['end_date']) && $end <= $start) {
    $errors['end_date'] = 'El vencimiento debe ser posterior a la fecha de inicio.';
}

$status = $in('status');
if (!isset(cs_policy_statuses()[$status])) $status = 'activa';
$cancelReason = $in('cancel_reason');
if ($status === 'cancelada' && !isset(cs_cancel_reasons()[$cancelReason])) {
    $errors['cancel_reason'] = 'Indica el motivo de cancelación.';
}

// ── Prima y comisión ─────────────────────────────────────────────────────────
$premium = cs_dec($_POST['premium_annual'] ?? '');
if ($premium === null || $premium <= 0) $errors['premium_annual'] = 'La prima anual debe ser mayor que 0.';

$freq = $in('payment_frequency');
if (!isset(cs_frequencies()[$freq])) $freq = 'anual';
$method = $in('payment_method');
if (!isset(cs_payment_methods()[$method])) $method = '';

$rateVal = null;
if ($in('commission_rate') !== '') {
    $rateVal = cs_dec($_POST['commission_rate']);
    if ($rateVal === null || $rateVal < 0 || $rateVal > 100) $errors['commission_rate'] = 'La comisión debe estar entre 0 y 100 %.';
}
$alertDays = (int)($_POST['renewal_alert_days'] ?? 30);
if ($alertDays < 1 || $alertDays > 365) $alertDays = 30;
$capital = cs_dec($_POST['insured_capital'] ?? '');
$deduct  = cs_dec($_POST['deductible'] ?? '');

// ── Coberturas: seleccionadas + extras separadas por coma ────────────────────
$covSel = array_values(array_filter(array_map('trim', (array)($_POST['coverages'] ?? [])), fn($x) => $x !== ''));
$covExt = array_values(array_filter(array_map('trim', explode(',', (string)($_POST['coverages_extra'] ?? ''))), fn($x) => $x !== ''));
$coverages = array_values(array_unique(array_merge($covSel, $covExt)));

if ($errors) {
    return ['ok' => false, 'errors' => $errors, 'old' => $_POST,
            'msg' => 'Revisa los campos marcados: hay ' . count($errors) . ' error(es).', 'type' => 'error'];
}

$data = [
    'policy_number'      => $number,
    'insurance_type'     => $type,
    'insurance_ramo'     => $in('insurance_ramo') ?: null,
    'company_id'         => $companyId, 'company_name_cache' => null,
    'client_id'          => $clientId,  'client_name_cache'  => null,
    'agent_id'           => $agentId ?: null, 'agent_name_cache' => null,
    'start_date'         => $start,
    'end_date'           => $end,
    'premium_annual'     => round($premium, 2),
    'premium_amount'     => round($premium / max(1, (int)(cs_frequencies()[$freq]['div'] ?? 1)), 2),
    'payment_frequency'  => $freq,
    'payment_method'     => $method ?: null,
    'status'             => $status,
    'coverages'          => json_encode($coverages, JSON_UNESCAPED_UNICODE),
    'insured_capital'    => $capital,
    'deductible'         => $deduct,
    'beneficiary'        => $in('beneficiary') ?: null,
    'insured_object'     => $in('insured_object') ?: null,
    'notes'              => $in('notes') ?: null,
    'renewal_alert_days' => $alertDays,
    'commission_rate'    => $rateVal,
];
cs_refresh_caches($data); // client/company/agent *_name_cache

if ($id > 0) {
    $set = implode(', ', array_map(fn($k) => "$k = ?", array_keys($data)));
    $pdo->prepare("UPDATE cs_polizas SET {$set}, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
        ->execute([...array_values($data), $id]);
    cs_audit_diff('polizas', $id, $before, $data, cs_pol_audit_fields());
    // refrescar el nº de póliza cacheado en los registros vinculados
    if ((string)$before['policy_number'] !== $number) {
        foreach (['cs_renovaciones', 'cs_siniestros', 'cs_comisiones', 'cs_facturas'] as $t) {
            try { $pdo->prepare("UPDATE {$t} SET policy_number_cache = ? WHERE policy_id = ?")->execute([$number, $id]); } catch (Throwable $e) {}
        }
    }
    $becameCancelled = $status === 'cancelada' && $before['status'] !== 'cancelada';
    $newId = $id;
    $msg = 'Póliza ' . $number . ' actualizada correctamente.';
} else {
    $data['origin']     = 'manual';
    $data['created_by'] = (int)($_SESSION['user_id'] ?? 1);
    $cols = implode(', ', array_keys($data));
    $ph   = implode(', ', array_fill(0, count($data), '?'));
    $pdo->prepare("INSERT INTO cs_polizas ({$cols}) VALUES ({$ph})")->execute(array_values($data));
    $newId = (int)$pdo->lastInsertId();
    cs_audit('polizas', $newId, 'crear', null, null, $number);
    cs_notify(1, 'poliza', 'Nueva póliza: ' . $number,
        (string)$data['client_name_cache'] . ' · ' . cs_type_label($type) . ' · ' . cs_money($data['premium_annual']) . '/año',
        'router.php?view=correduria_poliza_detalle&id=' . $newId);
    $becameCancelled = $status === 'cancelada';
    $msg = 'Póliza ' . $number . ' creada correctamente.';
}

// Cancelación: motivo al historial + cierre de gestiones de renovación vivas
if ($becameCancelled) {
    cs_audit('polizas', $newId, 'cambiar_estado', 'cancel_reason', null, cs_cancel_reasons()[$cancelReason] ?? $cancelReason);
    $pdo->prepare("UPDATE cs_renovaciones SET status = 'cancelado', cancelled_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP
                   WHERE policy_id = ? AND status IN ('pendiente','contactado','en_negociacion')")->execute([$newId]);
}

// Hook MOD-07: comisión del periodo actual (solo actúa en activa/pendiente)
cs_commission_calculate($newId);

if (!empty($_SERVER['HTTP_HX_REQUEST'])) {
    header('HX-Redirect: router.php?view=correduria_poliza_detalle&id=' . $newId . '&saved=1');
    return; // body vacío: HTMX navega al detalle
}
return ['ok' => true, 'id' => $newId, 'msg' => $msg];
