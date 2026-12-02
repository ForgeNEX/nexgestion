<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_companias.crear'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** COMPAÑÍAS · crear/editar (modal fetch → JSON). */
require_once __DIR__ . '/../includes/helpers.php';

$id = (int)($_POST['id'] ?? 0);
cs_require($id > 0 ? 'editar' : 'crear');

$in = fn(string $k) => trim((string)($_POST[$k] ?? ''));
$name = $in('name');
if ($name === '') return ['ok' => false, 'msg' => 'El nombre de la compañía es obligatorio.', 'type' => 'error'];

$st = $pdo->prepare('SELECT id FROM cs_companies WHERE name = ? AND id != ? AND deleted_at IS NULL');
$st->execute([$name, $id]);
if ($st->fetchColumn()) return ['ok' => false, 'msg' => 'Ya existe una compañía con ese nombre.', 'type' => 'error'];

$products = array_values(array_intersect((array)($_POST['products'] ?? []), array_keys(cs_insurance_types())));
$data = [
    'name' => $name, 'short_name' => $in('short_name') ?: mb_substr($name, 0, 12),
    'cif' => strtoupper($in('cif')) ?: null, 'phone' => $in('phone') ?: null, 'email' => $in('email') ?: null,
    'website' => $in('website') ?: null, 'address' => $in('address') ?: null, 'city' => $in('city') ?: null,
    'delegate_name' => $in('delegate_name') ?: null, 'delegate_phone' => $in('delegate_phone') ?: null,
    'delegate_email' => $in('delegate_email') ?: null,
    'products' => $products ? json_encode($products, JSON_UNESCAPED_UNICODE) : null,
    'payment_terms' => $in('payment_terms') ?: null,
    'is_active' => (int)($_POST['is_active'] ?? 1) ? 1 : 0,
    'notes' => $in('notes') ?: null,
];

if ($id > 0) {
    $before = cs_fetch('cs_companies', $id);
    if (!$before) return ['ok' => false, 'msg' => 'Compañía no encontrada.', 'type' => 'error'];
    $set = implode(', ', array_map(fn($k) => "$k = ?", array_keys($data)));
    $pdo->prepare("UPDATE cs_companies SET {$set}, updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([...array_values($data), $id]);
    cs_audit_diff('companias', $id, $before, $data, array_fill_keys(array_keys($data), true));
    // refrescar caché de nombre en registros vinculados
    foreach (['cs_polizas', 'cs_renovaciones', 'cs_cotizacion_opciones', 'cs_comisiones', 'cs_siniestros'] as $t) {
        try { $pdo->prepare("UPDATE {$t} SET company_name_cache = ? WHERE company_id = ?")->execute([$name, $id]); } catch (Throwable $e) {}
    }
    return ['ok' => true, 'id' => $id, 'msg' => 'Compañía actualizada.'];
}
$cols = implode(', ', array_keys($data));
$ph   = implode(', ', array_fill(0, count($data), '?'));
$pdo->prepare("INSERT INTO cs_companies ({$cols}) VALUES ({$ph})")->execute(array_values($data));
$newId = (int)$pdo->lastInsertId();
cs_audit('companias', $newId, 'crear', null, null, $name);
return ['ok' => true, 'id' => $newId, 'msg' => 'Compañía «' . $name . '» creada.'];
