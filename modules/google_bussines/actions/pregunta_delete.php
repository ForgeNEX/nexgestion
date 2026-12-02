<?php
/**
 * GOOGLE BUSINESS · pregunta_delete — elimina definitivamente una pregunta
 * (y su respuesta) de la ficha. POST id, con confirmación previa gbConfirm en
 * la vista. gb_preguntas no tiene soft delete en el esquema → DELETE físico,
 * dejando constancia en el historial de la ficha (tipo 'review').
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_reviews.eliminar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo = $GLOBALS['pdo'];
$id  = (int)($_POST['id'] ?? 0);

$preg = gb_fetch('gb_preguntas', $id);
if (!$preg) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La pregunta no existe o ya fue eliminada.']);
}

$pdo->prepare('DELETE FROM gb_preguntas WHERE id = ?')->execute([$id]);

$resumen = mb_strlen((string)$preg['pregunta']) > 80 ? mb_substr((string)$preg['pregunta'], 0, 80) . '…' : (string)$preg['pregunta'];
gb_historial_log((int)$preg['listing_id'], 'review',
    ((int)$preg['es_faq'] === 1 ? 'FAQ propia eliminada' : 'Pregunta eliminada') . ' — «' . $resumen . '»',
    (string)($preg['respuesta'] ?? ''), null);

return gb_action_respond(['ok' => true, 'id' => $id,
    'msg' => ((int)$preg['es_faq'] === 1 ? 'FAQ' : 'Pregunta') . ' «' . $resumen . '» eliminada.']);
