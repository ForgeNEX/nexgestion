<?php
/**
 * GOOGLE BUSINESS · review_responder — guarda la respuesta pública a una reseña.
 * Dos flujos desde la vista gb_reviews (gbPost):
 *   - Manual/IA: POST id + respuesta + origen (manual | ia). El usuario siempre
 *     aprueba el texto (el borrador IA solo rellena el textarea).
 *   - Automático: POST id + auto=1 → SOLO si la ficha tiene modo_ia='auto' y la
 *     reseña es 4-5★: genera la respuesta con gb_ai_generate y la publica
 *     directamente con origen 'auto'.
 * Efectos: respuesta + fecha_respuesta + origen_respuesta + respondida=1,
 * historial tipo 'review' y gb_completitud_refresh. Si la ficha es de cuenta
 * manual, además gb_tarea_crear («publicar esta respuesta en Google»).
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_reviews.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/ai.php';

$pdo = $GLOBALS['pdo'];
$id  = (int)($_POST['id'] ?? 0);

$review = gb_fetch('gb_reviews', $id);
if (!$review) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La reseña no existe.']);
}
$listing = gb_listing((int)$review['listing_id']);
if (!$listing) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La ficha de la reseña no existe o fue eliminada.']);
}

$auto  = !empty($_POST['auto']);
$autor = trim((string)($review['autor'] ?? '')) ?: 'Anónimo';

if ($auto) {
    // ── Respuesta automática (solo modo_ia='auto' y reseñas 4-5★) ────────────
    if (($listing['modo_ia'] ?? '') !== 'auto') {
        return gb_action_respond(['ok' => false, 'type' => 'error',
            'msg' => 'La ficha no está en modo IA automático — usa el borrador IA y apruébalo tú.']);
    }
    if ((int)$review['rating'] < 4) {
        return gb_action_respond(['ok' => false, 'type' => 'error',
            'msg' => 'La respuesta automática solo se permite en reseñas de 4-5 estrellas.']);
    }
    $ia = gb_ai_generate('reviews', '', ['listing' => $listing, 'review' => $review]);
    if (empty($ia['ok']) || trim((string)$ia['texto']) === '') {
        return gb_action_respond(['ok' => false, 'type' => 'error',
            'msg' => 'No se pudo generar la respuesta automática: ' . ($ia['error'] ?? 'respuesta vacía del proveedor.')]);
    }
    $respuesta = trim((string)$ia['texto']);
    $origen    = 'auto';
} else {
    $respuesta = trim((string)($_POST['respuesta'] ?? ''));
    $origen    = trim((string)($_POST['origen'] ?? 'manual'));
    if (!in_array($origen, ['manual', 'ia'], true)) $origen = 'manual';
    if ($respuesta === '') {
        return gb_action_respond(['ok' => false, 'type' => 'error',
            'msg' => 'Escribe la respuesta antes de publicarla.', 'errors' => ['respuesta' => 'La respuesta es obligatoria.']]);
    }
    if (mb_strlen($respuesta) > 4000) {
        return gb_action_respond(['ok' => false, 'type' => 'error',
            'msg' => 'La respuesta supera el máximo de 4.000 caracteres.', 'errors' => ['respuesta' => 'Máximo 4.000 caracteres.']]);
    }
}

$now       = date('Y-m-d H:i:s');
$yaExistia = (int)$review['respondida'] === 1;

$pdo->prepare('UPDATE gb_reviews SET respondida = 1, respuesta = ?, fecha_respuesta = ?, origen_respuesta = ? WHERE id = ?')
    ->execute([$respuesta, $now, $origen, $id]);

$origenLbl = ['manual' => 'manual', 'ia' => 'con borrador IA', 'auto' => 'automática (IA)'][$origen];
gb_historial_log((int)$listing['id'], 'review',
    ($yaExistia ? 'Respuesta actualizada' : 'Reseña respondida') . ' (' . $origenLbl . ') — ' . $autor . ' · ' . (int)$review['rating'] . '★',
    $yaExistia ? (string)($review['respuesta'] ?? '') : null,
    $respuesta);

gb_completitud_refresh((int)$listing['id']);

$msg = $auto
    ? 'Respuesta automática publicada para la reseña de ' . $autor . ' (' . (int)$review['rating'] . '★).'
    : ($yaExistia ? 'Respuesta actualizada.' : 'Respuesta publicada.');

if (gb_listing_es_manual((int)$listing['id'])) {
    $extracto = mb_strlen($respuesta) > 200 ? mb_substr($respuesta, 0, 200) . '…' : $respuesta;
    gb_tarea_crear((int)$listing['id'],
        'Publicar esta respuesta en Google — reseña de ' . $autor . ' (' . (int)$review['rating'] . '★)',
        "Ficha: {$listing['nombre']}\nReseña: " . trim((string)($review['texto'] ?? '')) . "\nRespuesta a publicar:\n" . $extracto,
        'review');
    $msg .= ' Ficha manual: añadida a Tareas pendientes para publicarla en Google.';
}

return gb_action_respond(['ok' => true, 'id' => $id, 'origen' => $origen, 'msg' => $msg]);
