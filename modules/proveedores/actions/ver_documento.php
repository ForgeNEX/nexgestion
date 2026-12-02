<?php
/** @var PDO $pdo */
// modules/proveedores/actions/ver_documento.php - Visor/descarga de documentos de proveedor.
// Sirve el fichero leyéndolo directamente del disco (no depende de que la ruta
// /uploads/... sea accesible vía el servidor web), con &download=1 para forzar
// descarga en vez de visualización inline.
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../includes/documentos_helper.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_perfil.ver'], ['GET']);
if (!$guard['ok']) return $guard;

$id = (int)($_GET['doc_id'] ?? 0);
$doc = null;
if ($id > 0) {
    try {
        $st = $pdo->prepare('SELECT * FROM prov_documentos WHERE id = ?');
        $st->execute([$id]);
        $doc = $st->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (Throwable $e) {}
}

$base = realpath(prov_documentos_root());
$abs  = ($doc && $base !== false) ? realpath($base . '/' . $doc['ruta_archivo']) : false;

if (!$doc || $abs === false || strpos($abs, $base) !== 0 || !is_file($abs)) {
    while (ob_get_level() > 0) { @ob_end_clean(); }
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Documento no encontrado.';
    return;
}

$filename = (string)$doc['nombre_archivo'];
$ext      = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
$mimes    = [
    'pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
    'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp',
    'csv' => 'text/csv', 'zip' => 'application/zip',
    'doc' => 'application/msword', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'xls' => 'application/vnd.ms-excel', 'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
];
$mime = $mimes[$ext] ?? 'application/octet-stream';

$ascii = preg_replace('/[^\x20-\x7E]/', '_', $filename) ?: 'documento';
$ascii = str_replace(['"', '\\'], '_', $ascii);

while (ob_get_level() > 0) { @ob_end_clean(); }
header('Content-Type: ' . $mime);
header('Content-Length: ' . (string)filesize($abs));
$disposition = !empty($_GET['download']) ? 'attachment' : 'inline';
header('Content-Disposition: ' . $disposition . '; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($filename));
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
readfile($abs);
return;
