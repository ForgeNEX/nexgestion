<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_documentos.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * DOCUMENTOS · edición de metadatos + toggle de visibilidad en portal.
 * Dos modos (los dos llaman por csPost → JSON):
 *   op=visibility → POST id + value(0|1): solo alterna cs_files.is_client_visible.
 *   sin op        → POST id + title + document_type + vínculos + expiry_date +
 *                   notes + is_client_visible (modal de edición completo).
 */
require_once __DIR__ . '/../includes/helpers.php';

cs_require('editar');

$id  = (int)($_POST['id'] ?? 0);
$doc = $id > 0 ? cs_fetch('cs_documents', $id) : null;
if (!$doc) return ['ok' => false, 'msg' => 'Documento no encontrado.', 'type' => 'error'];
$file = cs_fetch('cs_files', (int)$doc['file_id']);
if (!$file) return ['ok' => false, 'msg' => 'El fichero del documento no existe.', 'type' => 'error'];

// ── Toggle rápido de visibilidad (switch de la tabla) ───────────────────────
if ((string)($_POST['op'] ?? '') === 'visibility') {
    $to = (string)($_POST['value'] ?? '') === '1' ? 1 : 0;
    $pdo->prepare('UPDATE cs_files SET is_client_visible = ? WHERE id = ?')->execute([$to, (int)$file['id']]);
    $pdo->prepare("UPDATE cs_documents SET updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$id]);
    cs_audit('documentos', $id, 'editar', 'is_client_visible', (string)(int)$file['is_client_visible'], (string)$to);
    return ['ok' => true, 'id' => $id, 'msg' => $to
        ? '«' . $file['original_name'] . '» ahora es visible en el portal del cliente.'
        : '«' . $file['original_name'] . '» oculto del portal del cliente.'];
}

// ── Edición completa de metadatos ────────────────────────────────────────────
$title  = trim((string)($_POST['title'] ?? ''));
$type   = (string)($_POST['document_type'] ?? '');
$expiry = trim((string)($_POST['expiry_date'] ?? ''));

$errors = [];
if ($title === '') $errors['title'] = 'El título del documento es obligatorio.';
elseif (mb_strlen($title) > 180) $errors['title'] = 'El título no puede superar 180 caracteres.';
if (!isset(cs_document_types()[$type])) $errors['document_type'] = 'Tipo de documento no válido.';
if ($expiry !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $expiry)) $errors['expiry_date'] = 'La fecha de caducidad no es válida (AAAA-MM-DD).';
if ($errors) {
    return ['ok' => false, 'errors' => $errors, 'old' => $_POST,
            'msg' => reset($errors), 'type' => 'error'];
}

$clientId = (int)($_POST['client_id'] ?? 0);
$policyId = (int)($_POST['policy_id'] ?? 0);
$sinId    = (int)($_POST['siniestro_id'] ?? 0);
$after = [
    'document_type' => $type,
    'client_id'     => ($clientId > 0 && cs_fetch('cs_clients', $clientId)) ? $clientId : null,
    'policy_id'     => ($policyId > 0 && cs_fetch('cs_polizas', $policyId)) ? $policyId : null,
    'siniestro_id'  => ($sinId    > 0 && cs_fetch('cs_siniestros', $sinId)) ? $sinId    : null,
    'expiry_date'   => $expiry !== '' ? $expiry : null,
    'notes'         => trim((string)($_POST['notes'] ?? '')) ?: null,
];
$set = implode(', ', array_map(fn($k) => "$k = ?", array_keys($after)));
$pdo->prepare("UPDATE cs_documents SET {$set}, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
    ->execute([...array_values($after), $id]);
cs_audit_diff('documentos', $id, $doc, $after, array_fill_keys(array_keys($after), true));

// Título (nombre visible del fichero, conservando la extensión real)
$ext = strtolower((string)pathinfo((string)$file['stored_name'], PATHINFO_EXTENSION));
if ($ext !== '' && strtolower((string)pathinfo($title, PATHINFO_EXTENSION)) !== $ext) $title .= '.' . $ext;
if ($title !== (string)$file['original_name']) {
    $pdo->prepare('UPDATE cs_files SET original_name = ? WHERE id = ?')->execute([$title, (int)$file['id']]);
    cs_audit('documentos', $id, 'editar', 'title', (string)$file['original_name'], $title);
}

// Visibilidad en portal (hidden 0 + checkbox 1 del modal)
$vis = (string)($_POST['is_client_visible'] ?? '0') === '1' ? 1 : 0;
if ($vis !== (int)$file['is_client_visible']) {
    $pdo->prepare('UPDATE cs_files SET is_client_visible = ? WHERE id = ?')->execute([$vis, (int)$file['id']]);
    cs_audit('documentos', $id, 'editar', 'is_client_visible', (string)(int)$file['is_client_visible'], (string)$vis);
}

return ['ok' => true, 'id' => $id, 'msg' => 'Metadatos de «' . $title . '» actualizados.'];
