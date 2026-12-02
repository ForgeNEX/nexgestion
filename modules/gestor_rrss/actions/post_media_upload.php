<?php
// gestor_rrss · post_media_upload — añade media al composer. En preview NO se
// persisten ficheros: se acepta una URL (http/https/data:) o un fichero pequeño
// (<500 KB) que se devuelve como data-URI base64.
require __DIR__ . '/_guard.php';
$__g = gr_action_bootstrap(['view' => 'rrss_post_form', 'permission' => 'rrss_post_form.crear', 'methods' => ['POST']]);
if (empty($__g['ok'])) { return $__g; }

require_once __DIR__ . '/../includes/helpers.php';

$tipo = (string) ($_POST['tipo'] ?? '');

// ── Fichero subido → data-URI (límite 500 KB, sin persistencia) ─────────────
if (!empty($_FILES['file']['tmp_name']) && is_readable($_FILES['file']['tmp_name'])) {
    $size = (int) ($_FILES['file']['size'] ?? filesize($_FILES['file']['tmp_name']));
    if ($size > 500 * 1024) {
        return ['ok' => false, 'error' => 'El fichero supera los 500 KB permitidos en preview: usa una URL o un fichero más ligero.'];
    }
    $mime = (string) ($_FILES['file']['type'] ?? '');
    if ($mime === '' && function_exists('mime_content_type')) {
        $mime = (string) @mime_content_type($_FILES['file']['tmp_name']);
    }
    if ($mime === '') { $mime = 'application/octet-stream'; }
    if (!preg_match('#^(image|video)/#', $mime)) {
        return ['ok' => false, 'error' => 'Solo se admiten imágenes o vídeos (recibido: ' . $mime . ').'];
    }
    $uri = 'data:' . $mime . ';base64,' . base64_encode((string) file_get_contents($_FILES['file']['tmp_name']));
    if ($tipo === '') { $tipo = str_starts_with($mime, 'video/') ? 'video' : 'imagen'; }
    return ['ok' => true, 'url' => $uri, 'tipo' => $tipo];
}

// ── URL directa ─────────────────────────────────────────────────────────────
$url = trim((string) ($_POST['url'] ?? ''));
if ($url === '') {
    return ['ok' => false, 'error' => 'Indica una URL de imagen/vídeo o selecciona un fichero.'];
}
$esData = str_starts_with($url, 'data:image/') || str_starts_with($url, 'data:video/');
if (!$esData && !preg_match('#^https?://#i', $url)) {
    return ['ok' => false, 'error' => 'URL no válida: debe empezar por http(s):// o ser un data-URI de imagen/vídeo.'];
}
if ($tipo === '') {
    $tipo = (preg_match('/\.(mp4|webm|mov|m4v)(\?|$)/i', $url) || str_starts_with($url, 'data:video/'))
        ? 'video' : 'imagen';
}
if (!in_array($tipo, ['imagen', 'video'], true)) { $tipo = 'imagen'; }

return ['ok' => true, 'url' => $url, 'tipo' => $tipo];
