<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_cumplimiento.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * CUMPLIMIENTO · crear/editar documento normativo (modal del listado).
 * POST id=0|N + doc_type, client_id, policy_id (opcional), status (edición),
 * expiry_date, notes + adjunto opcional multipart `file`
 * (cs_file_store('cumplimiento', …)). Devuelve {ok,msg,id} (llamado con csPost).
 */
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/mod_cumplimiento.php';

cs_require('gestionar');

$id = (int)($_POST['id'] ?? 0);
$in = fn(string $k) => trim((string)($_POST[$k] ?? ''));

$type = $in('doc_type');
if (!isset(cs_compliance_types()[$type])) {
    return ['ok' => false, 'msg' => 'Selecciona un tipo de documento válido.', 'type' => 'error'];
}
$clientId = (int)($_POST['client_id'] ?? 0);
$client = $clientId > 0 ? cs_fetch('cs_clients', $clientId) : null;
if (!$client) return ['ok' => false, 'msg' => 'Selecciona el cliente del documento.', 'type' => 'error'];

$policyId = (int)($_POST['policy_id'] ?? 0) ?: null;
if ($policyId !== null) {
    $policy = cs_fetch('cs_polizas', $policyId, true);
    if (!$policy) return ['ok' => false, 'msg' => 'La póliza seleccionada no existe.', 'type' => 'error'];
    if ((int)$policy['client_id'] !== $clientId) {
        return ['ok' => false, 'msg' => 'La póliza ' . $policy['policy_number'] . ' no pertenece al cliente seleccionado.', 'type' => 'error'];
    }
}

$expiry = $in('expiry_date') ?: null;
$notes  = $in('notes') ?: null;

$before = $id > 0 ? cs_fetch('cs_compliance_docs', $id) : null;
if ($id > 0 && !$before) return ['ok' => false, 'msg' => 'Documento no encontrado.', 'type' => 'error'];

// Estado (solo edición; el alta siempre nace pendiente). Fechas coherentes.
$status = $in('status');
if (!isset(cs_compliance_statuses()[$status])) $status = $before['status'] ?? 'pendiente';
$issued = $before['issued_date'] ?? null;
$signed = $before['signed_date'] ?? null;
if (in_array($status, ['entregado', 'firmado'], true) && !$issued) $issued = date('Y-m-d');
if ($status === 'firmado' && !$signed) $signed = date('Y-m-d');
if ($status === 'pendiente') { $signed = null; }

$data = [
    'client_id' => $clientId, 'client_name_cache' => cs_client_name($client),
    'policy_id' => $policyId, 'doc_type' => $type, 'status' => $status,
    'issued_date' => $issued, 'signed_date' => $signed,
    'expiry_date' => $expiry, 'notes' => $notes,
];

if ($id > 0) {
    $set = implode(', ', array_map(fn($k) => "$k = ?", array_keys($data)));
    $pdo->prepare("UPDATE cs_compliance_docs SET {$set}, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
        ->execute([...array_values($data), $id]);
    cs_audit_diff('cumplimiento', $id, $before, $data, array_fill_keys(array_keys($data), true));
    $newId = $id;
    $msg = 'Documento «' . cs_compliance_types()[$type] . '» actualizado.';
} else {
    $cols = implode(', ', array_keys($data));
    $ph   = implode(', ', array_fill(0, count($data), '?'));
    $pdo->prepare("INSERT INTO cs_compliance_docs ({$cols}) VALUES ({$ph})")->execute(array_values($data));
    $newId = (int)$pdo->lastInsertId();
    cs_audit('cumplimiento', $newId, 'crear', null, null, cs_compliance_types()[$type] . ' · ' . cs_client_name($client));
    $msg = 'Documento «' . cs_compliance_types()[$type] . '» creado para ' . cs_client_name($client) . '.';
}

// Adjunto opcional (multipart) → File Storage compartido
if (!empty($_FILES['file']) && $_FILES['file']['error'] !== UPLOAD_ERR_NO_FILE) {
    $res = cs_file_store('cumplimiento', $newId, $type, 'file');
    if (!$res['ok']) {
        return ['ok' => true, 'id' => $newId,
                'msg' => $msg . ' Aviso: el adjunto no se pudo guardar (' . $res['error'] . ')', 'type' => 'error'];
    }
    $pdo->prepare("UPDATE cs_compliance_docs SET file_id = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
        ->execute([(int)$res['id'], $newId]);
    cs_audit('cumplimiento', $newId, 'editar', 'file_id', $before['file_id'] ?? null, (string)$res['id']);
    $msg .= ' Adjunto «' . $res['name'] . '» guardado.';
}

return ['ok' => true, 'id' => $newId, 'msg' => $msg];
