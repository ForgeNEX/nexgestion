<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_cumplimiento.ver'], ['GET']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * FICHEROS · descarga genérica de un adjunto cs_files por id.
 * GET id (+inline=1 para abrir en el navegador). Emite el body vía
 * cs_file_serve y hace `return;` (no-array): el router termina ahí.
 */
require_once __DIR__ . '/../includes/helpers.php';

cs_require('ver');

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) { http_response_code(404); echo 'Archivo no encontrado.'; return; }

cs_file_serve($id, (string)($_GET['inline'] ?? '') === '1');
return;
