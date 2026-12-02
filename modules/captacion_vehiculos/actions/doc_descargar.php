<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · doc_descargar — sirve el fichero de un documento de
 * la captación (descarga o vista en línea con ?inline=1).
 *
 * Solo lectura: no muta nada, no audita y no llama a cv_touch. Emite su propio
 * cuerpo (streaming) y termina con `return;` SIN array, como exige el contrato
 * de acciones (§1) para las respuestas que no son JSON.
 *
 * GET: doc (cv_documentos.id) — se acepta también doc_id; `id` queda libre para
 *      la captación en la URL de la ficha. Opcional: inline=1.
 */
require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_ficha.ver', 'capt_panel.ver'], ['GET']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/dominio.php';

// `id` en la URL de la ficha es SIEMPRE la captación: el documento viaja en
// `doc` (o `doc_id`) para que no haya ambigüedad posible.
$docId = (int)($_GET['doc'] ?? ($_GET['doc_id'] ?? 0));
$row   = $docId > 0 ? cv_fetch('cv_documentos', $docId) : null;

if (!$row || empty($row['path'])) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Documento no encontrado.';
    return;
}

// La captación debe existir y no estar borrada (visibilidad total dentro del CRM).
$c = cv_captacion((int)$row['captacion_id']);
if (!$c) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'La captación de este documento ya no existe.';
    return;
}

$abs = cv_documento_path((string)$row['path']);
if ($abs === null || !is_file($abs)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'El fichero ya no está disponible en el servidor.';
    return;
}

$nombre = (string)($row['filename'] ?: basename($abs));
$mime   = (string)($row['mime'] ?: 'application/octet-stream');
$inline = !empty($_GET['inline']);

while (ob_get_level() > 0) { @ob_end_clean(); }
if (!headers_sent()) {
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . (string)filesize($abs));
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment')
           . '; filename="' . str_replace('"', '', $nombre) . '"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=0, must-revalidate');
}
readfile($abs);
return;
