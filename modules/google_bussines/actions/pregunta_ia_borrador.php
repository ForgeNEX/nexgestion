<?php
/**
 * GOOGLE BUSINESS · pregunta_ia_borrador — borrador IA de respuesta a una
 * pregunta de la ficha. POST id → gb_ai_generate('reviews') con la ficha y la
 * clave 'pregunta' en $ctx (activa la rama de preguntas de gb_ai_plantillas).
 * Devuelve {ok, texto, proveedor}; el JS rellena el textarea y el usuario
 * SIEMPRE aprueba/edita antes de publicar. No toca la BD.
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_reviews.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/ai.php';

$id = (int)($_POST['id'] ?? 0);

$preg = gb_fetch('gb_preguntas', $id);
if (!$preg) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La pregunta no existe.']);
}
$listing = gb_listing((int)$preg['listing_id']);
if (!$listing) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La ficha de la pregunta no existe o fue eliminada.']);
}
if (!gb_ai_disponible()) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Las funciones de IA están desactivadas en Configuración.']);
}

$ia = gb_ai_generate('reviews',
    'Responde de forma breve y útil a esta pregunta de un cliente sobre el negocio: "' . (string)$preg['pregunta'] . '"',
    ['listing' => $listing, 'pregunta' => $preg, 'review' => null]);
if (empty($ia['ok']) || trim((string)$ia['texto']) === '') {
    return gb_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'No se pudo generar el borrador: ' . ($ia['error'] ?? 'respuesta vacía del proveedor.')]);
}

return gb_action_respond([
    'ok'        => true,
    'id'        => $id,
    'texto'     => trim((string)$ia['texto']),
    'proveedor' => (string)($ia['proveedor'] ?? ''),
    'msg'       => 'Borrador generado (' . ($ia['proveedor'] ?? 'IA') . ') — revísalo y edítalo antes de publicar.',
]);
