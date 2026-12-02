<?php
/**
 * GOOGLE BUSINESS · post_duplicar — duplica una publicación como borrador.
 * Copia tipo/título («(copia)»)/texto/imagen/botón/rango de fechas en la misma
 * ficha; limpia programación, fecha de publicación, error y lote multi-ficha.
 * Historial tipo 'post'.
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_posts.crear'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo = $GLOBALS['pdo'];
$now = date('Y-m-d H:i:s');

$id   = (int)($_POST['id'] ?? 0);
$post = $id ? gb_fetch('gb_posts', $id) : null;
if (!$post) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La publicación no existe.']);
}
$listingId = (int)$post['listing_id'];
$titulo    = (string)$post['titulo'];
if (mb_strlen($titulo) > 110) $titulo = mb_substr($titulo, 0, 110);
$titulo .= ' (copia)';

$pdo->prepare("INSERT INTO gb_posts (listing_id, tipo, titulo, texto, imagen_path, boton, boton_url,
                   fecha_inicio, fecha_fin, estado, origen_ia, created_at, updated_at)
               VALUES (?,?,?,?,?,?,?,?,?,'borrador',?,?,?)")
    ->execute([$listingId, $post['tipo'], $titulo, $post['texto'], $post['imagen_path'],
               $post['boton'], $post['boton_url'], $post['fecha_inicio'], $post['fecha_fin'],
               (int)$post['origen_ia'], $now, $now]);
$nuevoId = (int)$pdo->lastInsertId();

gb_historial_log($listingId, 'post', 'Publicación duplicada',
    '«' . (string)$post['titulo'] . '»', '«' . $titulo . '» (borrador)');

return gb_action_respond(['ok' => true, 'id' => $nuevoId,
    'msg' => 'Publicación duplicada como borrador «' . $titulo . '».']);
