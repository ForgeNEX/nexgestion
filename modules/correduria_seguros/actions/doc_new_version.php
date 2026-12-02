<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_documentos.subir'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * DOCUMENTOS · nueva versión sobre un documento existente.
 * POST id + file (multipart). Crea una fila cs_documents nueva con
 * version = anterior + 1 y parent_document_id = id (patrón del seed:
 * la versión anterior se conserva y la tabla la marca «sustituido»).
 * Hereda metadatos y visibilidad en portal del documento sustituido.
 */
require_once __DIR__ . '/../includes/helpers.php';

cs_require('subir');

$id  = (int)($_POST['id'] ?? 0);
$doc = $id > 0 ? cs_fetch('cs_documents', $id) : null;
if (!$doc) return ['ok' => false, 'msg' => 'Documento no encontrado.', 'type' => 'error'];
$oldFile = cs_fetch('cs_files', (int)$doc['file_id']);

$visible = (bool)($oldFile['is_client_visible'] ?? 0);
$file = cs_file_store('documentos', null, (string)$doc['document_type'], 'file', $visible);
if (!$file['ok']) return ['ok' => false, 'msg' => $file['error'], 'type' => 'error'];

$newVersion = (int)$doc['version'] + 1;
$pdo->prepare('INSERT INTO cs_documents (file_id, document_type, client_id, policy_id, siniestro_id, version, parent_document_id, expiry_date, notes)
               VALUES (?,?,?,?,?,?,?,?,?)')
    ->execute([(int)$file['id'], $doc['document_type'], $doc['client_id'], $doc['policy_id'], $doc['siniestro_id'],
               $newVersion, $id, $doc['expiry_date'], $doc['notes']]);
$newId = (int)$pdo->lastInsertId();
$pdo->prepare('UPDATE cs_files SET record_id = ? WHERE id = ?')->execute([$newId, (int)$file['id']]);

cs_audit('documentos', $newId, 'nueva_version', 'version', (string)$doc['version'], (string)$newVersion);

return ['ok' => true, 'id' => $newId,
        'msg' => 'Versión v' . $newVersion . ' de «' . ($oldFile['original_name'] ?? '#' . $id) . '» subida correctamente.'];
