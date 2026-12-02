<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_comisiones.configurar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * COMISIONES · alta/edición de estructura (cs_commission_structures).
 * POST: id, company_id, insurance_type, structure_type, rate, tiers_json,
 * payment_timing, is_active. Los tramos llegan como JSON [{min_premium,max_premium,rate}].
 */
require_once __DIR__ . '/../includes/helpers.php';

cs_require('configurar');

$id = (int)($_POST['id'] ?? 0);
$companyId = (int)($_POST['company_id'] ?? 0);
if (!cs_fetch('cs_companies', $companyId, true)) return ['ok' => false, 'msg' => 'Selecciona una compañía válida.', 'type' => 'error'];

$type = (string)($_POST['insurance_type'] ?? '');
if (!isset(cs_insurance_types()[$type])) return ['ok' => false, 'msg' => 'Selecciona un tipo de seguro.', 'type' => 'error'];

$structureType = (string)($_POST['structure_type'] ?? '');
if (!isset(cs_structure_types()[$structureType])) return ['ok' => false, 'msg' => 'Tipo de estructura no válido.', 'type' => 'error'];

$timing = (string)($_POST['payment_timing'] ?? 'al_emitir');
if (!in_array($timing, ['al_emitir', 'al_cobrar'], true)) $timing = 'al_emitir';

$rate = null; $tiers = null;
if ($structureType === 'escalonado') {
    $raw = json_decode((string)($_POST['tiers_json'] ?? '[]'), true);
    if (!is_array($raw)) $raw = [];
    $clean = [];
    foreach ($raw as $t) {
        $min = cs_dec($t['min_premium'] ?? '');
        $max = cs_dec($t['max_premium'] ?? '');
        $r   = cs_dec($t['rate'] ?? '');
        if ($r === null || $r < 0 || $r > 100) continue;
        $clean[] = ['min_premium' => $min ?? 0, 'max_premium' => $max, 'rate' => $r];
    }
    if (!$clean) return ['ok' => false, 'msg' => 'Añade al menos un tramo válido (con % entre 0 y 100).', 'type' => 'error'];
    usort($clean, fn($a, $b) => $a['min_premium'] <=> $b['min_premium']);
    $tiers = json_encode($clean, JSON_UNESCAPED_UNICODE);
} else {
    $rate = cs_dec($_POST['rate'] ?? '');
    if ($rate === null || $rate < 0) return ['ok' => false, 'msg' => 'Indica el ' . ($structureType === 'fijo' ? 'importe fijo' : '% de comisión') . '.', 'type' => 'error'];
    if ($structureType === 'porcentaje' && $rate > 100) return ['ok' => false, 'msg' => 'El % no puede superar 100.', 'type' => 'error'];
}

// Evitar duplicados compañía+tipo activos
$st = $pdo->prepare('SELECT id FROM cs_commission_structures WHERE company_id = ? AND insurance_type = ? AND id != ?');
$st->execute([$companyId, $type, $id]);
if ($st->fetchColumn()) return ['ok' => false, 'msg' => 'Ya existe una estructura para esa compañía y tipo de seguro. Edítala en su lugar.', 'type' => 'error'];

$data = [
    'company_id' => $companyId, 'insurance_type' => $type, 'structure_type' => $structureType,
    'rate' => $rate, 'tiers' => $tiers, 'payment_timing' => $timing,
    'is_active' => (int)($_POST['is_active'] ?? 1) ? 1 : 0,
];

if ($id > 0) {
    $before = cs_fetch('cs_commission_structures', $id);
    if (!$before) return ['ok' => false, 'msg' => 'Estructura no encontrada.', 'type' => 'error'];
    $set = implode(', ', array_map(fn($k) => "$k = ?", array_keys($data)));
    $pdo->prepare("UPDATE cs_commission_structures SET {$set} WHERE id = ?")->execute([...array_values($data), $id]);
    cs_audit_diff('comisiones_config', $id, $before, $data, array_fill_keys(array_keys($data), true));
    return ['ok' => true, 'id' => $id, 'msg' => 'Estructura de comisión actualizada.'];
}
$cols = implode(', ', array_keys($data));
$ph   = implode(', ', array_fill(0, count($data), '?'));
$pdo->prepare("INSERT INTO cs_commission_structures ({$cols}) VALUES ({$ph})")->execute(array_values($data));
$newId = (int)$pdo->lastInsertId();
cs_audit('comisiones_config', $newId, 'crear', null, null, $type . ' @ cia ' . $companyId);
return ['ok' => true, 'id' => $newId, 'msg' => 'Estructura de comisión creada.'];
