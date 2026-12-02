<?php
/**
 * GOOGLE BUSINESS · foto_ver — sirve el binario de una foto (GET id) con el
 * mime de la fila, Content-Length y caché privada, validando con
 * gb_storage_path que el fichero no escapa de storage/. Si no existe la fila
 * o el fichero, responde 404 con un SVG placeholder inline para no romper
 * los <img>. Emite su propio body → return; (contrato de acciones, regla 2).
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_fotos.ver'], ['GET']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

if (!function_exists('gb_foto_ver_404')) {
    /** 404 con imagen SVG placeholder (cámara estilizada) para no romper <img>. */
    function gb_foto_ver_404(): void {
        while (ob_get_level() > 0) { @ob_end_clean(); }
        http_response_code(404);
        header('Content-Type: image/svg+xml; charset=utf-8');
        header('Cache-Control: private, no-store');
        echo '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 320 200" width="320" height="200">'
           . '<rect width="320" height="200" fill="#f1f5f9"/>'
           . '<g fill="none" stroke="#cbd5e1" stroke-width="6" stroke-linecap="round" stroke-linejoin="round">'
           . '<rect x="92" y="78" width="136" height="88" rx="12"/>'
           . '<path d="M130 78 l12 -16 h36 l12 16"/>'
           . '<circle cx="160" cy="120" r="24"/>'
           . '</g>'
           . '<text x="160" y="46" text-anchor="middle" font-family="sans-serif" font-size="13" fill="#94a3b8">Foto no disponible</text>'
           . '</svg>';
    }
}

$id   = (int)($_GET['id'] ?? 0);
$foto = $id > 0 ? gb_fetch('gb_fotos', $id) : null;
if (!$foto) { gb_foto_ver_404(); return; }

$abs = gb_storage_path((string)$foto['path']);
if ($abs === null || !is_file($abs)) { gb_foto_ver_404(); return; }

while (ob_get_level() > 0) { @ob_end_clean(); }
header('Content-Type: ' . (string)($foto['mime'] ?: 'application/octet-stream'));
header('Content-Length: ' . (string)filesize($abs));
header('Cache-Control: private, max-age=3600');
readfile($abs);
return;
