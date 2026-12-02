<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_documentos.subir'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * DOCUMENTOS · subida de documento nuevo (multipart desde el slide-over).
 * POST file + title + document_type + client_id/policy_id/siniestro_id +
 * expiry_date + notes + is_client_visible. El título pasa a ser el nombre
 * visible del fichero (original_name, conservando la extensión real).
 */
require_once __DIR__ . '/../includes/helpers.php';

cs_require('subir');

$title = trim((string)($_POST['title'] ?? ''));
$type  = (string)($_POST['document_type'] ?? '');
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

// Vínculos opcionales: se descartan si la entidad ya no existe
$clientId = (int)($_POST['client_id'] ?? 0);
$policyId = (int)($_POST['policy_id'] ?? 0);
$sinId    = (int)($_POST['siniestro_id'] ?? 0);
$clientId = ($clientId > 0 && cs_fetch('cs_clients', $clientId))    ? $clientId : null;
$policyId = ($policyId > 0 && cs_fetch('cs_polizas', $policyId))    ? $policyId : null;
$sinId    = ($sinId    > 0 && cs_fetch('cs_siniestros', $sinId))    ? $sinId    : null;

$visible = (string)($_POST['is_client_visible'] ?? '0') === '1';
$file = cs_file_store('documentos', null, $type, 'file', $visible);
if (!$file['ok']) return ['ok' => false, 'msg' => $file['error'], 'type' => 'error'];

// El título es el nombre visible: conservar la extensión del fichero subido
$ext = strtolower((string)pathinfo((string)$file['name'], PATHINFO_EXTENSION));
if ($ext !== '' && strtolower((string)pathinfo($title, PATHINFO_EXTENSION)) !== $ext) $title .= '.' . $ext;

$pdo->prepare('INSERT INTO cs_documents (file_id, document_type, client_id, policy_id, siniestro_id, version, expiry_date, notes)
               VALUES (?,?,?,?,?,1,?,?)')
    ->execute([(int)$file['id'], $type, $clientId, $policyId, $sinId,
               $expiry !== '' ? $expiry : null, trim((string)($_POST['notes'] ?? '')) ?: null]);
$id = (int)$pdo->lastInsertId();

// El fichero apunta a su documento y toma el título como nombre visible
$pdo->prepare('UPDATE cs_files SET record_id = ?, original_name = ? WHERE id = ?')
    ->execute([$id, $title, (int)$file['id']]);

cs_audit('documentos', $id, 'crear', null, null, $title);

return ['ok' => true, 'id' => $id, 'msg' => 'Documento «' . $title . '» subido correctamente.'];
