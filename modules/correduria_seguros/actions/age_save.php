<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_agentes.crear'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** AGENTES · crear/editar (modal fetch → JSON). Notifica hitos de objetivo. */
require_once __DIR__ . '/../includes/helpers.php';

$id = (int)($_POST['id'] ?? 0);
cs_require($id > 0 ? 'editar' : 'crear');

$in = fn(string $k) => trim((string)($_POST[$k] ?? ''));
if ($in('first_name') === '' || $in('last_name') === '') {
    return ['ok' => false, 'msg' => 'Nombre y apellidos son obligatorios.', 'type' => 'error'];
}
$status = $in('status');
if (!isset(cs_agent_statuses()[$status])) $status = 'activo';
$contract = $in('contract_type');
if ($contract !== '' && !isset(cs_contract_types()[$contract])) $contract = null;
$profile = $in('commission_profile');
if ($profile !== '' && !isset(cs_commission_profiles()[$profile])) $profile = null;

$data = [
    'first_name' => $in('first_name'), 'last_name' => $in('last_name'),
    'email' => $in('email') ?: null, 'phone' => $in('phone') ?: null,
    'nif' => strtoupper($in('nif')) ?: null, 'hire_date' => $in('hire_date') ?: null,
    'contract_type' => $contract ?: null, 'license_number' => $in('license_number') ?: null,
    'license_expiry' => $in('license_expiry') ?: null, 'status' => $status,
    'commission_profile' => $profile ?: null, 'monthly_target' => cs_dec($_POST['monthly_target'] ?? ''),
];

if ($id > 0) {
    $before = cs_fetch('cs_agents', $id);
    if (!$before) return ['ok' => false, 'msg' => 'Agente no encontrado.', 'type' => 'error'];
    $set = implode(', ', array_map(fn($k) => "$k = ?", array_keys($data)));
    $pdo->prepare("UPDATE cs_agents SET {$set}, updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([...array_values($data), $id]);
    cs_audit_diff('agentes', $id, $before, $data, array_fill_keys(array_keys($data), true));
    $name = cs_agent_name($data);
    foreach (['cs_polizas', 'cs_comisiones'] as $t) {
        try { $pdo->prepare("UPDATE {$t} SET agent_name_cache = ? WHERE agent_id = ?")->execute([$name, $id]); } catch (Throwable $e) {}
    }
    return ['ok' => true, 'id' => $id, 'msg' => 'Agente actualizado.'];
}
$cols = implode(', ', array_keys($data));
$ph   = implode(', ', array_fill(0, count($data), '?'));
$pdo->prepare("INSERT INTO cs_agents ({$cols}) VALUES ({$ph})")->execute(array_values($data));
$newId = (int)$pdo->lastInsertId();
cs_audit('agentes', $newId, 'crear', null, null, cs_agent_name($data));
return ['ok' => true, 'id' => $newId, 'msg' => 'Agente creado.'];
