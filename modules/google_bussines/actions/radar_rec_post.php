<?php
/**
 * GOOGLE BUSINESS · radar_rec_post — convierte una recomendación del radar en
 * un borrador de publicación: texto redactado con IA (gb_ai_generate 'posts')
 * sobre el tema de la recomendación, la recomendación pasa a estado 'post' y
 * se devuelve el enlace al editor de Publicaciones.
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_radar.crear'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/ai.php';

$pdo = $GLOBALS['pdo'];
$id  = (int)($_POST['id'] ?? 0);

$rec = gb_fetch('gb_recomendaciones', $id);
if (!$rec) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La recomendación no existe.']);
}
if (in_array((string)$rec['estado'], ['post', 'hecha', 'descartada'], true)) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Esta recomendación ya fue gestionada (' . $rec['estado'] . ').']);
}
$listing = gb_listing((int)$rec['listing_id']);
if (!$listing) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La ficha de la recomendación no existe.']);
}

// Tema del post: keyword asociada si la hay, si no el título de la recomendación.
$tema = (string)$rec['titulo'];
if (!empty($rec['keyword_id'])) {
    $kw = gb_fetch('gb_keywords', (int)$rec['keyword_id']);
    if ($kw) $tema = (string)$kw['keyword'];
}

$origenIa = 0;
$texto    = (string)($rec['detalle'] ?? '');
$ia = gb_ai_generate('posts',
    'Redacta el texto de una publicación de Google Business (máx. 1200 caracteres, en español, con una llamada a la acción) sobre: ' . $tema
    . '. Contexto de la recomendación del radar: ' . (string)($rec['detalle'] ?? ''),
    ['listing' => $listing, 'tema' => $tema, 'tipo_post' => 'novedad']);
if (!empty($ia['ok']) && trim((string)$ia['texto']) !== '') {
    $texto    = function_exists('mb_substr') ? mb_substr(trim((string)$ia['texto']), 0, 1500) : substr(trim((string)$ia['texto']), 0, 1500);
    $origenIa = 1;
}

$now    = date('Y-m-d H:i:s');
$titulo = function_exists('mb_substr') ? mb_substr('Radar · ' . $tema, 0, 120) : substr('Radar · ' . $tema, 0, 120);
$pdo->prepare("INSERT INTO gb_posts (listing_id, tipo, titulo, texto, boton, estado, origen_ia, created_at, updated_at)
               VALUES (?,?,?,?,'mas_info','borrador',?,?,?)")
    ->execute([(int)$rec['listing_id'], 'novedad', $titulo, $texto, $origenIa, $now, $now]);
$postId = (int)$pdo->lastInsertId();

$pdo->prepare("UPDATE gb_recomendaciones SET estado = 'post', updated_at = ? WHERE id = ?")->execute([$now, $id]);
gb_historial_log((int)$rec['listing_id'], 'post', 'Borrador desde el radar', null, $titulo);

$link = 'router.php?view=gb_posts&listing_id=' . (int)$rec['listing_id'] . '&post_id=' . $postId;
return gb_action_respond(['ok' => true, 'post_id' => $postId, 'link' => $link,
    'msg' => 'Borrador de publicación creado' . ($origenIa ? ' con IA (' . ($ia['proveedor'] ?? '') . ')' : '') . '. Revísalo en Publicaciones antes de publicar.']);
