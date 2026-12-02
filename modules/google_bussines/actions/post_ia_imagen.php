<?php
/**
 * GOOGLE BUSINESS · post_ia_imagen — genera la imagen de una publicación.
 * Sin proveedor de imagen en el preview: gb_svg_placeholder crea un SVG a
 * disco (storage/fotos/) con el título/tema y un color según el tipo de post.
 *
 * DECISIÓN de servido: la imagen del post vive en gb_posts.imagen_path (path
 * relativo del módulo), pero gb_foto_url solo sirve filas de gb_fotos vía
 * foto_ver. Por eso el SVG generado se registra TAMBIÉN en gb_fotos (origen
 * 'ia', categoría 'productos', estado 'subida'): así el preview del editor y
 * las miniaturas del listado se sirven con una URL real (foto_ver) en vez de
 * exponer rutas de disco, y la imagen queda disponible en la galería de la
 * ficha. Devuelve JSON {ok, path, foto_id, url}.
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_posts.crear', 'gb_posts.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/ai.php';

$pdo = $GLOBALS['pdo'];
$now = date('Y-m-d H:i:s');

$listingId = (int)($_POST['listing_id'] ?? 0);
$texto     = trim((string)($_POST['texto'] ?? ($_POST['tema'] ?? '')));
$tipo      = trim((string)($_POST['tipo'] ?? 'novedad'));

$listing = $listingId ? gb_listing($listingId) : null;
if (!$listing) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La ficha no existe o fue eliminada.']);
}
if ($texto === '') {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Indica el título o tema para generar la imagen.']);
}
if (!gb_ai_disponible()) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Las funciones de IA están desactivadas en Configuración.']);
}

$color = ['novedad' => '#2563eb', 'oferta' => '#ea580c', 'evento' => '#7c3aed'][$tipo] ?? '#6366f1';
$path  = gb_svg_placeholder($texto, $color);
if ($path === null) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'No se pudo escribir la imagen generada en el servidor.']);
}

$abs = gb_storage_path($path);
$pdo->prepare("INSERT INTO gb_fotos (listing_id, categoria, path, filename, mime, size, estado, fecha_subida, origen, created_at)
               VALUES (?,?,?,?,?,?,'subida',?,?,?)")
    ->execute([$listingId, 'productos', $path, basename($path), 'image/svg+xml',
               $abs !== null ? (int)filesize($abs) : 0, $now, 'ia', $now]);
$fotoId = (int)$pdo->lastInsertId();

gb_historial_log($listingId, 'foto', 'Imagen generada con IA', null, $path . ' (para publicación)');

return gb_action_respond([
    'ok'      => true,
    'path'    => $path,
    'foto_id' => $fotoId,
    'url'     => gb_foto_url($fotoId),
    'msg'     => 'Imagen generada y añadida a la galería de la ficha.',
]);
