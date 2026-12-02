<?php
/**
 * FLOTA · doc_descargar — sirve un documento (GET id). Por defecto descarga
 * como attachment con su nombre original; con &inline=1 lo muestra tal cual en
 * el navegador (visor del ojo, pestaña nueva). Emite su propio body → return;.
 */
require_once __DIR__ . '/_guard.php';
$guard = flota_action_bootstrap(__FILE__, ['flota_vehiculo.ver'], ['GET']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$id  = (int)($_GET['id'] ?? 0);
$doc = $id > 0 ? fl_fetch('fl_documentos', $id) : null;
$abs = $doc ? fl_documento_path((string)$doc['path']) : null;

if (!$doc || $abs === null || !is_file($abs)) {
    while (ob_get_level() > 0) { @ob_end_clean(); }
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Documento no encontrado.';
    return;
}

// Nombre original saneado para la cabecera (ASCII) + variante UTF-8 (RFC 5987)
$filename = (string)$doc['filename'];
$ascii    = preg_replace('/[^\x20-\x7E]/', '_', $filename) ?: 'documento';
$ascii    = str_replace(['"', '\\'], '_', $ascii);

while (ob_get_level() > 0) { @ob_end_clean(); }
header('Content-Type: ' . (string)($doc['mime'] ?: 'application/octet-stream'));
header('Content-Length: ' . (string)filesize($abs));
$disposition = !empty($_GET['inline']) ? 'inline' : 'attachment';
header('Content-Disposition: ' . $disposition . '; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($filename));
header('Cache-Control: private, no-store');
readfile($abs);
return;
