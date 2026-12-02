<?php
/**
 * BLOG · blog_upload_image — sube una imagen a storage/uploads.
 * POST multipart {file}. Devuelve {ok, path, url}.
 */
require_once __DIR__ . '/_guard.php';
$guard = bg_action_bootstrap(__FILE__, ['blog_posts.crear', 'blog_posts.editar'], ['POST']);
if (!$guard['ok']) {
    return bg_action_out($guard);
}

$err  = null;
$path = bg_save_upload('file', $err);
if ($path === null) {
    return bg_action_out(['ok' => false, 'error' => $err ?? ('No se pudo subir la imagen (formato no válido o tamaño superior a ' . BG_UPLOAD_MAX_MB . ' MB).')]);
}

return bg_action_out(['ok' => true, 'path' => $path, 'url' => bg_image_url($path)]);
