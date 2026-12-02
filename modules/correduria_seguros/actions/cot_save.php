<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_cotizacion_form.crear', 'correduria_cotizacion_form.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * COTIZACIONES · crear/editar cabecera + reemplazo completo de opciones.
 * POST id=0|N + campos del formulario (cotizacion_form.php):
 *   client_id, prospect_id, renewal_policy_id, insurance_type, risk_description,
 *   insured_object, insured_capital, valid_until, agent_id, notes,
 *   opt[i][company_id|product_name|premium_annual|coverages|exclusions|deductible|notes],
 *   opt_recommended (índice de la opción marcada como recomendada).
 * Éxito HTMX → HX-Redirect al detalle (+saved=1). Error → {ok:false,errors,old}.
 */
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/mod_cotizaciones.php';

$id = (int)($_POST['id'] ?? 0);
cs_require($id > 0 ? 'editar' : 'crear');

$in = fn(string $k) => trim((string)($_POST[$k] ?? ''));
$errors = [];

$quote = null;
if ($id > 0) {
    $quote = cs_fetch('cs_cotizaciones', $id);
    if (!$quote) return ['ok' => false, 'msg' => 'Cotización no encontrada.', 'type' => 'error'];
}

// ── Destinatario: cliente O prospecto obligatorio ────────────────────────────
$clientId   = (int)($_POST['client_id'] ?? 0);
$prospectId = (int)($_POST['prospect_id'] ?? 0);
$renewalId  = (int)($_POST['renewal_policy_id'] ?? 0);
if ($clientId > 0 && !cs_fetch('cs_clients', $clientId, true)) $errors['client_id'] = 'El cliente seleccionado no existe.';
if ($prospectId > 0 && !cs_fetch('cs_prospectos', $prospectId, true)) $prospectId = 0;
if ($renewalId > 0 && !cs_fetch('cs_polizas', $renewalId, true)) $renewalId = 0;
if ($clientId <= 0 && $prospectId <= 0) $errors['client_id'] = 'Selecciona un cliente o vincula un prospecto.';

// ── Tipo, riesgo y validez ───────────────────────────────────────────────────
$type = $in('insurance_type');
if (!isset(cs_insurance_types()[$type])) $errors['insurance_type'] = 'Selecciona el tipo de seguro.';

$risk = $in('risk_description');
if ($risk === '') $errors['risk_description'] = 'Describe el riesgo a cotizar.';

$validUntil = $in('valid_until');
if ($validUntil === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $validUntil)) {
    $errors['valid_until'] = 'Indica la fecha de validez de la propuesta.';
} elseif ($id === 0 && $validUntil <= date('Y-m-d')) {
    $errors['valid_until'] = 'La fecha de validez debe ser futura.';
}

$agentId = (int)($_POST['agent_id'] ?? 0);
if ($agentId <= 0 || !cs_fetch('cs_agents', $agentId, true)) $errors['agent_id'] = 'Selecciona el agente responsable.';

$capital = cs_dec($_POST['insured_capital'] ?? '');

// ── Opciones del repetidor (mín. 1 con compañía y prima > 0) ────────────────
$optIn  = is_array($_POST['opt'] ?? null) ? $_POST['opt'] : [];
$recIdx = (int)($_POST['opt_recommended'] ?? 0);
$options = [];
foreach ($optIn as $i => $o) {
    if (!is_array($o)) continue;
    $ciaId   = (int)($o['company_id'] ?? 0);
    $premium = cs_dec($o['premium_annual'] ?? '');
    $product = trim((string)($o['product_name'] ?? ''));
    $isEmpty = $ciaId <= 0 && $premium === null && $product === ''
        && trim((string)($o['coverages'] ?? '')) === '' && trim((string)($o['notes'] ?? '')) === '';
    if ($isEmpty) continue; // fila vacía del repetidor

    if ($ciaId <= 0 || !cs_fetch('cs_companies', $ciaId, true)) {
        $errors['options'] = 'La opción ' . ((int)$i + 1) . ' no tiene compañía seleccionada.';
        continue;
    }
    if ($premium === null || $premium <= 0) {
        $errors['options'] = 'La opción ' . ((int)$i + 1) . ' necesita una prima anual mayor que 0.';
        continue;
    }
    $split = fn(string $s) => array_values(array_filter(array_map('trim', explode(',', $s)), fn($x) => $x !== ''));
    $options[] = [
        'company_id'      => $ciaId,
        'product_name'    => $product !== '' ? $product : null,
        'premium_annual'  => round($premium, 2),
        'premium_monthly' => round($premium / 12, 2),
        'coverages'       => json_encode($split((string)($o['coverages'] ?? '')), JSON_UNESCAPED_UNICODE),
        'exclusions'      => json_encode($split((string)($o['exclusions'] ?? '')), JSON_UNESCAPED_UNICODE),
        'deductible'      => cs_dec($o['deductible'] ?? ''),
        'is_recommended'  => (int)$i === $recIdx ? 1 : 0,
        'notes'           => trim((string)($o['notes'] ?? '')) ?: null,
    ];
}
if (!$options && empty($errors['options'])) $errors['options'] = 'Añade al menos una opción con compañía y prima anual.';

if ($errors) {
    return ['ok' => false, 'errors' => $errors, 'old' => $_POST,
            'msg' => 'Revisa los campos marcados: hay ' . count($errors) . ' error(es).', 'type' => 'error'];
}

$data = [
    'client_id'         => $clientId ?: null,
    'client_name_cache' => null,
    'agent_id'          => $agentId,
    'prospect_id'       => $prospectId ?: null,
    'renewal_policy_id' => $renewalId ?: null,
    'insurance_type'    => $type,
    'risk_description'  => $risk,
    'insured_object'    => $in('insured_object') ?: null,
    'insured_capital'   => $capital,
    'valid_until'       => $validUntil,
    'notes'             => $in('notes') ?: null,
];
cs_refresh_caches($data); // client_name_cache desde client_id

$auditFields = ['client_name_cache' => 'Cliente', 'agent_id' => 'Agente', 'insurance_type' => 'Tipo',
                'risk_description' => 'Riesgo', 'insured_object' => 'Objeto', 'insured_capital' => 'Capital',
                'valid_until' => 'Válida hasta', 'notes' => 'Notas'];

if ($id > 0) {
    $set = implode(', ', array_map(fn($k) => "$k = ?", array_keys($data)));
    $pdo->prepare("UPDATE cs_cotizaciones SET {$set}, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
        ->execute([...array_values($data), $id]);
    cs_audit_diff('cotizaciones', $id, $quote, $data, $auditFields);
    $newId = $id;
    $num   = (string)$quote['quote_number'];
    $msg   = 'Cotización ' . $num . ' actualizada correctamente.';
} else {
    $num = cs_number('COT', 'cs_cotizaciones', 'quote_number');
    $cols = implode(', ', array_keys($data));
    $ph   = implode(', ', array_fill(0, count($data), '?'));
    $pdo->prepare("INSERT INTO cs_cotizaciones (quote_number, status, {$cols}) VALUES (?, 'borrador', {$ph})")
        ->execute([$num, ...array_values($data)]);
    $newId = (int)$pdo->lastInsertId();
    cs_audit('cotizaciones', $newId, 'crear', null, null, $num);
    cs_notify(1, 'cotizacion', 'Nueva cotización ' . $num,
        cs_type_label($type) . ' · ' . count($options) . ' opción(es)',
        'router.php?view=correduria_cotizacion_detalle&id=' . $newId);
    $msg = 'Cotización ' . $num . ' creada correctamente.';
}

// Reemplazo completo de las opciones (el form siempre envía el set entero)
$pdo->prepare('DELETE FROM cs_cotizacion_opciones WHERE cotizacion_id = ?')->execute([$newId]);
$stO = $pdo->prepare('INSERT INTO cs_cotizacion_opciones (cotizacion_id, company_id, company_name_cache, product_name, premium_annual, premium_monthly, coverages, exclusions, deductible, is_recommended, is_selected, notes, sort_order)
                      VALUES (?,?,?,?,?,?,?,?,?,?,0,?,?)');
foreach ($options as $j => $o) {
    $cia = cs_fetch('cs_companies', (int)$o['company_id'], true);
    $stO->execute([$newId, $o['company_id'], $cia ? (string)$cia['name'] : null, $o['product_name'],
                   $o['premium_annual'], $o['premium_monthly'], $o['coverages'], $o['exclusions'],
                   $o['deductible'], $o['is_recommended'], $o['notes'], $j]);
}

if (!empty($_SERVER['HTTP_HX_REQUEST'])) {
    header('HX-Redirect: router.php?view=correduria_cotizacion_detalle&id=' . $newId . '&saved=1');
    return; // body vacío: HTMX navega al detalle
}
return ['ok' => true, 'id' => $newId, 'msg' => $msg];
