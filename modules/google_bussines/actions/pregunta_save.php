<?php
/**
 * GOOGLE BUSINESS · pregunta_save — publica una FAQ propia del negocio.
 * Modal «Publicar FAQ» de gb_reviews (gbPost con FormData): POST listing_id +
 * pregunta + respuesta → fila gb_preguntas con es_faq=1, sin autor (la publica
 * el negocio) y respuesta ya rellena (origen 'manual'). Errores de validación
 * → {ok:false, errors:{campo:msg}} para pintado inline bajo cada campo.
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_reviews.crear'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo = $GLOBALS['pdo'];

$listingId = (int)($_POST['listing_id'] ?? 0);
$pregunta  = trim((string)($_POST['pregunta'] ?? ''));
$respuesta = trim((string)($_POST['respuesta'] ?? ''));

$listing = $listingId ? gb_listing($listingId) : null;
if (!$listing) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La ficha no existe o fue eliminada.']);
}

$errors = [];
if ($pregunta === '') {
    $errors['pregunta'] = 'Escribe la pregunta frecuente.';
} elseif (mb_strlen($pregunta) > 300) {
    $errors['pregunta'] = 'La pregunta es demasiado larga (máx. 300 caracteres).';
}
if ($respuesta === '') {
    $errors['respuesta'] = 'Una FAQ propia se publica siempre con su respuesta.';
} elseif (mb_strlen($respuesta) > 4000) {
    $errors['respuesta'] = 'La respuesta supera el máximo de 4.000 caracteres.';
}
if ($errors) {
    return gb_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Revisa los campos marcados del formulario.', 'errors' => $errors, 'old' => $_POST]);
}

$now = date('Y-m-d H:i:s');
$st = $pdo->prepare('INSERT INTO gb_preguntas (listing_id, autor, pregunta, fecha, respuesta, fecha_respuesta, origen_respuesta, es_faq, created_at)
                     VALUES (?,?,?,?,?,?,?,1,?)');
$st->execute([$listingId, null, $pregunta, $now, $respuesta, $now, 'manual', $now]);
$nuevoId = (int)$pdo->lastInsertId();

$resumen = mb_strlen($pregunta) > 80 ? mb_substr($pregunta, 0, 80) . '…' : $pregunta;
gb_historial_log($listingId, 'review', 'FAQ propia publicada — «' . $resumen . '»', null, $respuesta);

$msg = 'FAQ «' . $resumen . '» publicada.';
if (gb_listing_es_manual($listingId)) {
    gb_tarea_crear($listingId,
        'Publicar esta FAQ en Google — «' . $resumen . '»',
        "Ficha: {$listing['nombre']}\nPregunta: $pregunta\nRespuesta:\n$respuesta",
        'cambio');
    $msg .= ' Ficha manual: añadida a Tareas pendientes para publicarla en Google.';
}

return gb_action_respond(['ok' => true, 'id' => $nuevoId, 'msg' => $msg]);
