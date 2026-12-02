<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_documentos.ver'], ['GET']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * DOCUMENTOS · descarga del fichero de un documento.
 * GET id (+inline=1 opcional para abrir en el navegador). Emite el body
 * vía cs_file_serve y hace `return;` (no-array): el router termina ahí.
 */
require_once __DIR__ . '/../includes/helpers.php';

cs_require('ver');

$id  = (int)($_GET['id'] ?? 0);
$doc = $id > 0 ? cs_fetch('cs_documents', $id) : null;
if (!$doc) { http_response_code(404); echo 'Documento no encontrado.'; return; }

cs_audit('documentos', $id, 'descargar');
cs_file_serve((int)$doc['file_id'], (string)($_GET['inline'] ?? '') === '1');
return;
