<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · foto_ver — sirve una foto de la galería.
 *
 * Nunca se enlaza la ruta de disco: la URL la construye cv_foto_url() y aquí se
 * resuelve el fichero con cv_storage_path(), que valida que la ruta guardada no
 * escape de storage/. Emite su propio body (§1.2) y hace `return;` sin array.
 * GET: id (cv_fotos.id)
 */

require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_panel.ver'], ['GET']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/dominio.php';

$pdo = $GLOBALS['pdo'];
$id  = (int)($_GET['id'] ?? 0);

/** Respuesta corta y explícita cuando la imagen no está disponible. */
$fallar = function (int $code, string $msg): void {
    if (!headers_sent()) {
        http_response_code($code);
        header('Content-Type: text/plain; charset=utf-8');
    }
    echo $msg;
};

$foto = null;
if ($id > 0) {
    try {
        $st = $pdo->prepare('SELECT * FROM cv_fotos WHERE id = ?');
        $st->execute([$id]);
        $foto = $st->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (Throwable $e) { $foto = null; }
}

if (!$foto) { $fallar(404, 'Foto no encontrada.'); return; }

$rel = (string)($foto['path'] ?? '');
$abs = $rel !== '' ? cv_storage_path($rel) : null;
if ($abs === null || !is_file($abs) || !is_readable($abs)) {
    $fallar(404, 'El fichero de la foto ya no está disponible.');
    return;
}

$mime = (string)($foto['mime'] ?? '');
if ($mime === '') {
    $mime = cv_mime_from_ext(strtolower((string)pathinfo($abs, PATHINFO_EXTENSION)));
}
// SVG servido en línea: se fuerza descarga para no ejecutar scripts embebidos.
$inline = strpos($mime, 'image/') === 0 && $mime !== 'image/svg+xml';

while (ob_get_level() > 0) { @ob_end_clean(); }
if (!headers_sent()) {
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . (string)filesize($abs));
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment')
         . '; filename="' . rawurlencode((string)($foto['filename'] ?: basename($abs))) . '"');
    header('Cache-Control: private, max-age=86400');
    header('X-Content-Type-Options: nosniff');
}
readfile($abs);
return;
