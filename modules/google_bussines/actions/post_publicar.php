<?php
/**
 * GOOGLE BUSINESS · post_publicar — publica ahora una publicación (simulado).
 * estado → 'publicado', fecha_publicado = ahora, error_msg limpio. Si la ficha
 * es de cuenta manual (regla dura 11) crea la gb_tarea con el contenido a
 * copiar en Google. Historial tipo 'post' + refresco de completitud.
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_posts.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo = $GLOBALS['pdo'];
$now = date('Y-m-d H:i:s');

$id   = (int)($_POST['id'] ?? 0);
$post = $id ? gb_fetch('gb_posts', $id) : null;
if (!$post) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La publicación no existe.']);
}
if ($post['estado'] === 'publicado') {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La publicación «' . $post['titulo'] . '» ya está publicada.']);
}
$listingId = (int)$post['listing_id'];

$pdo->prepare("UPDATE gb_posts SET estado = 'publicado', fecha_publicado = ?, error_msg = NULL, updated_at = ? WHERE id = ?")
    ->execute([$now, $now, $id]);

gb_historial_log($listingId, 'post', 'Publicación', (string)$post['estado'],
    'publicado — «' . (string)$post['titulo'] . '»');

$msg = 'Publicación «' . $post['titulo'] . '» publicada.';

if (gb_listing_es_manual($listingId)) {
    $boton = (string)$post['boton'];
    gb_tarea_crear($listingId, 'Publicar en Google: «' . (string)$post['titulo'] . '»',
        "Tipo: " . (gb_tipos_post()[$post['tipo']]['label'] ?? $post['tipo'])
        . "\nTexto:\n" . (string)$post['texto']
        . ($boton !== '' && $boton !== 'ninguno'
            ? "\nBotón: " . (gb_botones_post()[$boton]['label'] ?? $boton) . ' → ' . (string)$post['boton_url']
            : '')
        . (!empty($post['imagen_path']) ? "\nImagen: " . (string)$post['imagen_path'] : ''),
        'cambio');
    $msg = 'Publicación «' . $post['titulo'] . '» marcada como publicada; añadida a tareas pendientes para copiarla a mano en Google (cuenta manual).';
}

gb_completitud_refresh($listingId);

return gb_action_respond(['ok' => true, 'id' => $id, 'msg' => $msg]);
