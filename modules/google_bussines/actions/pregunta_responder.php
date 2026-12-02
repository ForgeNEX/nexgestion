<?php
/**
 * GOOGLE BUSINESS · pregunta_responder — responde (o edita la respuesta de)
 * una pregunta de la ficha. POST id + respuesta + origen (manual | ia) desde
 * el panel inline de la vista gb_reviews (tab Preguntas). Guarda respuesta +
 * fecha_respuesta + origen_respuesta e historial 'review'. Si la ficha es de
 * cuenta manual, además gb_tarea_crear para publicarla a mano en Google.
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_reviews.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo = $GLOBALS['pdo'];
$id  = (int)($_POST['id'] ?? 0);

$preg = gb_fetch('gb_preguntas', $id);
if (!$preg) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La pregunta no existe.']);
}
$listing = gb_listing((int)$preg['listing_id']);
if (!$listing) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La ficha de la pregunta no existe o fue eliminada.']);
}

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

$now       = date('Y-m-d H:i:s');
$yaExistia = trim((string)($preg['respuesta'] ?? '')) !== '';

$pdo->prepare('UPDATE gb_preguntas SET respuesta = ?, fecha_respuesta = ?, origen_respuesta = ? WHERE id = ?')
    ->execute([$respuesta, $now, $origen, $id]);

$resumen = mb_strlen((string)$preg['pregunta']) > 80 ? mb_substr((string)$preg['pregunta'], 0, 80) . '…' : (string)$preg['pregunta'];
gb_historial_log((int)$listing['id'], 'review',
    ($yaExistia ? 'Respuesta de pregunta actualizada' : 'Pregunta respondida') . ' (' . ($origen === 'ia' ? 'con borrador IA' : 'manual') . ') — «' . $resumen . '»',
    $yaExistia ? (string)$preg['respuesta'] : null,
    $respuesta);

$msg = $yaExistia ? 'Respuesta actualizada.' : 'Respuesta publicada.';
if (gb_listing_es_manual((int)$listing['id'])) {
    $extracto = mb_strlen($respuesta) > 200 ? mb_substr($respuesta, 0, 200) . '…' : $respuesta;
    gb_tarea_crear((int)$listing['id'],
        'Publicar esta respuesta en Google — pregunta «' . $resumen . '»',
        "Ficha: {$listing['nombre']}\nPregunta: {$preg['pregunta']}\nRespuesta a publicar:\n" . $extracto,
        'review');
    $msg .= ' Ficha manual: añadida a Tareas pendientes para publicarla en Google.';
}

return gb_action_respond(['ok' => true, 'id' => $id, 'origen' => $origen, 'msg' => $msg]);
