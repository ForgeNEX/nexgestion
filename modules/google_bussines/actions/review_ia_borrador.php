<?php
/**
 * GOOGLE BUSINESS · review_ia_borrador — borrador IA de respuesta a una reseña.
 * POST id → gb_ai_generate('reviews') con la ficha y la fila de la reseña.
 * Devuelve {ok, texto, proveedor} y el JS rellena el textarea (el usuario
 * SIEMPRE revisa/edita y aprueba antes de publicar — modo sugerir y aprobar).
 * No toca la BD: solo genera texto.
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_reviews.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/ai.php';

$id = (int)($_POST['id'] ?? 0);

$review = gb_fetch('gb_reviews', $id);
if (!$review) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La reseña no existe.']);
}
$listing = gb_listing((int)$review['listing_id']);
if (!$listing) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La ficha de la reseña no existe o fue eliminada.']);
}
if (!gb_ai_disponible()) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Las funciones de IA están desactivadas en Configuración.']);
}

$ia = gb_ai_generate('reviews', '', ['listing' => $listing, 'review' => $review]);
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
