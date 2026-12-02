<?php
/**
 * gobf_facdoc_file · Sirve el fichero de un justificante adjunto de factura
 * (gob_factura_documentos → gob_finanzas/storage/). Emite los bytes y return;,
 * igual que gobf_fac_pdf emite su HTML (el enlace se abre con hx-boost="false"
 * y target="_blank", nunca por htmx).
 *
 * Seguridad: el nombre SIEMPRE se toma de la fila de BD y se pasa por
 * basename(), nunca del querystring — no hay ruta que el usuario pueda componer,
 * así que no hay path traversal posible.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_finanzas_action_bootstrap(__FILE__, ['gobf_facturas.ver'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';

$id  = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$doc = $id > 0 ? gob_fetch('gob_factura_documentos', $id) : null;
if (!$doc || empty($doc['file_name'])) {
    http_response_code(404);
    echo 'Documento no encontrado o sin fichero adjunto.';
    return;
}

$path = app_module_upload_dir('gob_finanzas') . '/' . basename((string)$doc['file_name']);
if (!is_file($path)) {
    http_response_code(404);
    echo 'El fichero ya no está disponible en storage/.';
    return;
}

$ext  = strtolower(pathinfo($path, PATHINFO_EXTENSION));
$mime = [
    'pdf' => 'application/pdf', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
    'gif' => 'image/gif', 'webp' => 'image/webp', 'txt' => 'text/plain; charset=utf-8',
    'csv' => 'text/csv; charset=utf-8', 'xml' => 'application/xml',
][$ext] ?? 'application/octet-stream';

// Nombre de descarga legible: quita el prefijo fac{ID}_{uniqid}_ del guardado.
$descarga = preg_replace('/^fac\d+_[0-9a-f]+_/i', '', basename((string)$doc['file_name'])) ?: 'justificante';

if (!headers_sent()) {
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . (string)filesize($path));
    header('Content-Disposition: inline; filename="' . str_replace('"', '', $descarga) . '"');
    header('X-Content-Type-Options: nosniff');
}
readfile($path);
return;
