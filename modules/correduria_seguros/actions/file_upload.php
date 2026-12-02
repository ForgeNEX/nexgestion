<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_documentos.subir'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * FICHEROS · subida genérica de adjuntos para cualquier dominio del CRM
 * (File Storage compartido, sin fila cs_documents).
 * POST multipart: file + module (slug del dominio) + record_id (opcional) +
 * file_type (opcional) + is_client_visible (opcional, 0|1).
 * Devuelve {ok, id, name} — contrato para los llamadores de otros módulos.
 */
require_once __DIR__ . '/../includes/helpers.php';

cs_require('subir');

$module = preg_replace('/[^a-z0-9_]/', '', strtolower(trim((string)($_POST['module'] ?? ''))));
if ($module === '') return ['ok' => false, 'msg' => 'Falta el módulo de destino del adjunto.', 'type' => 'error'];

$recordId = (int)($_POST['record_id'] ?? 0) ?: null;
$fileType = trim((string)($_POST['file_type'] ?? '')) ?: null;
$visible  = (string)($_POST['is_client_visible'] ?? '0') === '1';

$res = cs_file_store($module, $recordId, $fileType, 'file', $visible);
if (!$res['ok']) return ['ok' => false, 'msg' => $res['error'], 'type' => 'error'];

return ['ok' => true, 'id' => (int)$res['id'], 'name' => (string)$res['name'],
        'msg' => 'Archivo «' . $res['name'] . '» subido.'];
