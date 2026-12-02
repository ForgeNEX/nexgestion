<?php
/**
 * FLOTA · foto_ver — sirve el binario de una foto (GET id) con el mime de la
 * fila, Content-Length y caché privada. Si no existe la fila o el fichero,
 * responde 404 con un SVG placeholder inline para no romper los <img>.
 * Emite su propio body → return; (contrato de acciones, regla 2).
 */
require_once __DIR__ . '/_guard.php';
$guard = flota_action_bootstrap(__FILE__, ['flota_panel.ver'], ['GET']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

if (!function_exists('fl_foto_ver_404')) {
    /** 404 con imagen SVG placeholder (coche estilizado) para no romper <img>. */
    function fl_foto_ver_404(): void {
        while (ob_get_level() > 0) { @ob_end_clean(); }
        http_response_code(404);
        header('Content-Type: image/svg+xml; charset=utf-8');
        header('Cache-Control: private, no-store');
        echo '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 320 200" width="320" height="200">'
           . '<rect width="320" height="200" fill="#f1f5f9"/>'
           . '<g fill="none" stroke="#cbd5e1" stroke-width="6" stroke-linecap="round" stroke-linejoin="round">'
           . '<path d="M70 128 l16 -34 a12 12 0 0 1 11 -7 h126 a12 12 0 0 1 11 7 l16 34"/>'
           . '<rect x="58" y="126" width="204" height="34" rx="10"/>'
           . '<circle cx="105" cy="162" r="14"/><circle cx="215" cy="162" r="14"/>'
           . '</g>'
           . '<text x="160" y="52" text-anchor="middle" font-family="sans-serif" font-size="13" fill="#94a3b8">Foto no disponible</text>'
           . '</svg>';
    }
}

$id   = (int)($_GET['id'] ?? 0);
$foto = $id > 0 ? fl_fetch('fl_fotos', $id) : null;
if (!$foto) { fl_foto_ver_404(); return; }

$abs = fl_storage_path((string)$foto['path']);
if ($abs === null || !is_file($abs)) { fl_foto_ver_404(); return; }

while (ob_get_level() > 0) { @ob_end_clean(); }
header('Content-Type: ' . (string)($foto['mime'] ?: 'application/octet-stream'));
header('Content-Length: ' . (string)filesize($abs));
header('Cache-Control: private, max-age=3600');
readfile($abs);
return;
