<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_siniestros.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * SINIESTROS · asignar/actualizar perito.
 * POST id + adjuster_name (obligatorio), adjuster_phone, adjuster_company,
 * adjuster_assigned_at (fecha visita) + report (informe breve → gestión
 * 'perito' en el timeline). Si el expediente estaba abierto pasa a
 * pendiente_peritacion.
 */
require_once __DIR__ . '/../includes/mod_siniestros.php';

cs_require('editar');
$id  = (int)($_POST['id'] ?? 0);
$sin = cs_fetch('cs_siniestros', $id);
if (!$sin) return ['ok' => false, 'msg' => 'Siniestro no encontrado.', 'type' => 'error'];

$in = fn(string $k) => trim((string)($_POST[$k] ?? ''));

$name = $in('adjuster_name');
if ($name === '') {
    return ['ok' => false, 'errors' => ['adjuster_name' => 'El nombre del perito es obligatorio.'], 'old' => $_POST,
            'msg' => 'Indica el nombre del perito.', 'type' => 'error'];
}
$phone = $in('adjuster_phone');
if ($phone !== '' && !preg_match('/^[+\d][\d\s\-()]{8,15}$/', $phone)) {
    return ['ok' => false, 'errors' => ['adjuster_phone' => 'Teléfono no válido (9-12 dígitos).'], 'old' => $_POST,
            'msg' => 'Revisa el teléfono del perito.', 'type' => 'error'];
}
$visit = $in('adjuster_assigned_at');
if ($visit === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $visit)) $visit = date('Y-m-d');

$after = [
    'adjuster_name'        => $name,
    'adjuster_phone'       => $phone ?: null,
    'adjuster_company'     => $in('adjuster_company') ?: null,
    'adjuster_assigned_at' => $visit,
];
$isNew = empty($sin['adjuster_name']);
if ($isNew && $sin['status'] === 'abierto') $after['status'] = 'pendiente_peritacion';

$set = implode(', ', array_map(fn($k) => "$k = ?", array_keys($after)));
$pdo->prepare("UPDATE cs_siniestros SET {$set}, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
    ->execute([...array_values($after), $id]);
cs_audit_diff('siniestros', $id, $sin, $after, array_fill_keys(array_keys($after), true));

$report = $in('report');
$desc = ($isNew ? 'Perito asignado: ' : 'Peritación actualizada: ') . $name
      . ($after['adjuster_company'] ? ' (' . $after['adjuster_company'] . ')' : '')
      . '. Visita ' . cs_date_es($visit) . '.'
      . ($report !== '' ? ' Informe: ' . $report : '');
cs_sin_gestion($id, 'perito', $desc, $visit);

return ['ok' => true, 'id' => $id,
        'msg' => ($isNew ? 'Perito asignado a ' : 'Peritación actualizada en ') . $sin['claim_number'] . '.'];
