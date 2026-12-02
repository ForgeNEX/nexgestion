<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · contacto_audio — streaming de la grabación de audio
 * de un contacto (cv_contactos.audio_*), patrón foto_ver.php: la ruta guardada
 * se resuelve y valida con cv_storage_path() (anti path-escape), se emite el
 * body propio y se hace `return;` sin array (§1.2 del BUILD_SPEC).
 *
 * Convención de ids del módulo: `id` es SIEMPRE la captación; el contacto viaja
 * como contacto_id. Se valida la pertenencia contacto ↔ captación: un contacto
 * de otra captación responde 404.
 *
 * GET: id (cv_captaciones.id), contacto_id (cv_contactos.id)
 */
require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_ficha.ver', 'capt_panel.ver'], ['GET']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/dominio.php';

$pdo    = $GLOBALS['pdo'];
$captId = (int)($_GET['id'] ?? $_GET['captacion_id'] ?? 0);
$ctId   = (int)($_GET['contacto_id'] ?? 0);

/** Respuesta corta y explícita cuando el audio no está disponible. */
$fallar = function (int $code, string $msg): void {
    if (!headers_sent()) {
        http_response_code($code);
        header('Content-Type: text/plain; charset=utf-8');
    }
    echo $msg;
};

$ct = null;
if ($ctId > 0) {
    try {
        $st = $pdo->prepare('SELECT * FROM cv_contactos WHERE id = ?');
        $st->execute([$ctId]);
        $ct = $st->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (Throwable $e) { $ct = null; }
}

if (!$ct || $captId <= 0 || (int)$ct['captacion_id'] !== $captId) {
    $fallar(404, 'La grabación no existe o no pertenece a esta captación.');
    return;
}

$rel = (string)($ct['audio_path'] ?? '');
$abs = $rel !== '' ? cv_storage_path($rel) : null;
if ($abs === null || !is_file($abs) || !is_readable($abs)) {
    $fallar(404, 'El fichero de audio ya no está disponible.');
    return;
}

$mime = (string)($ct['audio_mime'] ?? '');
if ($mime === '' || stripos($mime, 'audio/') !== 0) $mime = 'application/octet-stream';

while (ob_get_level() > 0) { @ob_end_clean(); }
if (!headers_sent()) {
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . (string)filesize($abs));
    header('Content-Disposition: inline; filename="' . rawurlencode((string)($ct['audio_nombre'] ?: basename($abs))) . '"');
    header('Accept-Ranges: none');
    header('Cache-Control: private, max-age=86400');
    header('X-Content-Type-Options: nosniff');
}
readfile($abs);
return;
