<?php
/**
 * GOOGLE BUSINESS · post_ia_texto — redacta el texto de una publicación con IA.
 * gb_ai_generate('posts', prompt, ['listing'=>ficha, 'tema'=>…, 'tipo_post'=>…])
 * (regla dura 13: SOLO vía la capa de includes/ai.php; con proveedor 'plantillas'
 * funciona sin red). Devuelve JSON {ok, texto, proveedor} recortado a 1500.
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_posts.crear', 'gb_posts.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/ai.php';

$listingId = (int)($_POST['listing_id'] ?? 0);
$tema      = trim((string)($_POST['tema'] ?? ''));
$tipo      = trim((string)($_POST['tipo'] ?? 'novedad'));
if (!isset(gb_tipos_post()[$tipo])) $tipo = 'novedad';

$listing = $listingId ? gb_listing($listingId) : null;
if (!$listing) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La ficha no existe o fue eliminada.']);
}
if ($tema === '') {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Indica el tema de la publicación para la IA.']);
}
if (!gb_ai_disponible()) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Las funciones de IA están desactivadas en Configuración.']);
}

$prompt = 'Redacta el texto de una publicación de Google Business Profile de tipo «'
        . (gb_tipos_post()[$tipo]['label'] ?? $tipo) . '» sobre: ' . $tema
        . '. Máximo 1500 caracteres, directo, con una llamada a la acción al final. Sin hashtags ni comillas.';

$r = gb_ai_generate('posts', $prompt, ['listing' => $listing, 'tema' => $tema, 'tipo_post' => $tipo]);
if (!$r['ok']) {
    return gb_action_respond(['ok' => false, 'type' => 'error',
        'msg' => $r['error'] ?? 'No se pudo generar el texto con IA.']);
}
$texto = trim((string)$r['texto']);
if (mb_strlen($texto) > 1500) $texto = rtrim(mb_substr($texto, 0, 1497)) . '…';

return gb_action_respond(['ok' => true, 'texto' => $texto, 'proveedor' => (string)$r['proveedor'],
    'msg' => 'Texto redactado con IA (' . (string)$r['proveedor'] . ') — revísalo antes de guardar.']);
