<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_cliente_form.crear', 'correduria_cliente_form.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * CLIENTES · crear/editar.
 * POST id=0|N + campos. Éxito HTMX → HX-Redirect a la ficha (+saved=1).
 * Éxito fetch → {ok:true,id}. Error → {ok:false,errors,old} y la vista del
 * formulario repinta con errores inline.
 */
require_once __DIR__ . '/../includes/helpers.php';

$id = (int)($_POST['id'] ?? 0);
cs_require($id > 0 ? 'editar' : 'crear');

$in = fn(string $k) => trim((string)($_POST[$k] ?? ''));
$errors = [];

$type = $in('client_type');
if (!isset(cs_client_types()[$type])) $type = 'particular';

$first = $in('first_name'); $last = $in('last_name'); $company = $in('company_name');
if ($type === 'particular') {
    if ($first === '') $errors['first_name'] = 'El nombre es obligatorio.';
    if ($last === '')  $errors['last_name']  = 'Los apellidos son obligatorios.';
    $company = null;
} else {
    if ($company === '') $errors['company_name'] = 'La razón social es obligatoria.';
    $first = null; $last = null;
}

$nif = strtoupper($in('nif'));
if ($nif === '') $errors['nif'] = 'El NIF/NIE/CIF es obligatorio.';
elseif (!cs_nif_valid($nif)) $errors['nif'] = 'Formato de NIF/NIE/CIF no válido.';
else {
    $st = $pdo->prepare('SELECT id FROM cs_clients WHERE nif = ? AND id != ? AND deleted_at IS NULL');
    $st->execute([$nif, $id]);
    if ($st->fetchColumn()) $errors['nif'] = 'Ya existe un cliente con este NIF.';
}

$email = $in('email');
if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors['email'] = 'El email no tiene un formato válido.';

$movil = $in('phone_mobile');
if ($movil !== '' && !preg_match('/^[+\d][\d\s\-()]{8,15}$/', $movil)) $errors['phone_mobile'] = 'Teléfono no válido.';

$agentId = (int)($_POST['agent_id'] ?? 0);
if ($agentId <= 0 || !cs_fetch('cs_agents', $agentId, true)) $errors['agent_id'] = 'Selecciona el agente responsable.';

$status = $in('status');
if (!isset(cs_client_statuses()[$status])) $status = 'activo';
$origin = $in('origin');
if (!isset(cs_client_origins()[$origin])) $origin = 'manual';

$gdpr     = (int)($_POST['gdpr_consent'] ?? 0) ? 1 : 0;
$gdprDate = $gdpr ? ($in('gdpr_consent_date') ?: date('Y-m-d')) : null;
$portal   = (int)($_POST['portal_access'] ?? 0) ? 1 : 0;

if ($errors) {
    return ['ok' => false, 'errors' => $errors, 'old' => $_POST,
            'msg' => 'Revisa los campos marcados: hay ' . count($errors) . ' error(es).', 'type' => 'error'];
}

$data = [
    'client_type' => $type, 'first_name' => $first, 'last_name' => $last, 'company_name' => $company,
    'nif' => $nif, 'email' => $email ?: null, 'phone_mobile' => $movil ?: null,
    'phone_landline' => $in('phone_landline') ?: null, 'address' => $in('address') ?: null,
    'city' => $in('city') ?: null, 'province' => $in('province') ?: null,
    'postal_code' => $in('postal_code') ?: null,
    'birth_date' => $type === 'particular' ? ($in('birth_date') ?: null) : null,
    'occupation' => $in('occupation') ?: null, 'status' => $status, 'origin' => $origin,
    'agent_id' => $agentId, 'notes' => $in('notes') ?: null,
    'gdpr_consent' => $gdpr, 'gdpr_consent_date' => $gdprDate, 'portal_access' => $portal,
];

$auditFields = array_fill_keys(array_keys($data), true);

if ($id > 0) {
    $before = cs_fetch('cs_clients', $id);
    if (!$before) return ['ok' => false, 'msg' => 'Cliente no encontrado.', 'type' => 'error'];
    $set = implode(', ', array_map(fn($k) => "$k = ?", array_keys($data)));
    $pdo->prepare("UPDATE cs_clients SET {$set}, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
        ->execute([...array_values($data), $id]);
    cs_audit_diff('clientes', $id, $before, $data, $auditFields);
    // refrescar cachés de nombre en registros vinculados
    $newName = cs_client_name($data + ['client_type' => $type]);
    foreach (['cs_polizas', 'cs_renovaciones', 'cs_cotizaciones', 'cs_siniestros', 'cs_comisiones', 'cs_facturas', 'cs_tickets', 'cs_compliance_docs'] as $t) {
        try { $pdo->prepare("UPDATE {$t} SET client_name_cache = ? WHERE " . ($t === 'cs_comisiones' ? 'policy_id IN (SELECT id FROM cs_polizas WHERE client_id = ?)' : 'client_id = ?'))->execute([$newName, $id]); } catch (Throwable $e) {}
    }
    $newId = $id;
    $msg = 'Cliente actualizado correctamente.';
} else {
    $cols = implode(', ', array_keys($data));
    $ph   = implode(', ', array_fill(0, count($data), '?'));
    $pdo->prepare("INSERT INTO cs_clients ({$cols}) VALUES ({$ph})")->execute(array_values($data));
    $newId = (int)$pdo->lastInsertId();
    cs_audit('clientes', $newId, 'crear', null, null, cs_client_name($data + ['client_type' => $type]));
    // Automatización "Bienvenida nuevo cliente" (MOD-10, regla pre-construida)
    cs_send_template('welcome', $newId);
    cs_notify(1, 'cliente', 'Nuevo cliente: ' . cs_client_name($data + ['client_type' => $type]),
        'Alta por ' . cs_client_origins()[$origin]['label'], 'router.php?view=correduria_cliente_detalle&id=' . $newId);
    $msg = 'Cliente creado correctamente.';
}

if (!empty($_SERVER['HTTP_HX_REQUEST'])) {
    header('HX-Redirect: router.php?view=correduria_cliente_detalle&id=' . $newId . '&saved=1');
    return; // body vacío: HTMX navega a la ficha
}
return ['ok' => true, 'id' => $newId, 'msg' => $msg];
