<?php
/**
 * BLOG · blog_post_status — publicar / despublicar / programar un post.
 * POST {id, status[, publish_at]}.
 */
require_once __DIR__ . '/_guard.php';
$guard = bg_action_bootstrap(__FILE__, ['blog_posts.editar'], ['POST']);
if (!$guard['ok']) {
    return bg_action_out($guard);
}

$id     = (int)($_POST['id'] ?? 0);
$status = trim((string)($_POST['status'] ?? ''));
$p      = $id ? bg_post($id) : null;

if (!$p) {
    return bg_action_out(['ok' => false, 'msg' => 'El post no existe.', 'type' => 'error']);
}
if (!in_array($status, ['draft', 'scheduled', 'published'], true)) {
    return bg_action_out(['ok' => false, 'msg' => 'Estado no válido.', 'type' => 'error']);
}

$publishAt = trim((string)($_POST['publish_at'] ?? ''));
if ($publishAt !== '') {
    $ts = strtotime($publishAt);
    $publishAt = $ts ? date('Y-m-d H:i:s', $ts) : '';
}
if ($publishAt === '') {
    $publishAt = (string)($p['publish_at'] ?? '');
}

if ($status === 'scheduled' && $publishAt === '') {
    return bg_action_out(['ok' => false, 'msg' => 'Para programar el post hace falta una fecha de publicación.', 'type' => 'error']);
}
if ($status === 'published' && $publishAt === '') {
    $publishAt = date('Y-m-d H:i:s');
}

$pdo->prepare("UPDATE blog_posts SET status = ?, publish_at = ?, updated_at = " . bg_sql_now($pdo) . " WHERE id = ?")
    ->execute([$status, $publishAt !== '' ? $publishAt : null, $id]);

$labels = ['draft' => 'borrador', 'scheduled' => 'programado', 'published' => 'publicado'];
bg_post_history($id, 'Estado cambiado a ' . $labels[$status]);

return bg_action_out(['ok' => true, 'status' => $status, 'msg' => 'Post ' . $labels[$status] . '.', 'type' => 'success']);
