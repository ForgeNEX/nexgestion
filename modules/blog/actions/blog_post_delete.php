<?php
/**
 * BLOG · blog_post_delete — elimina un post con todo lo asociado
 * (tags del post, eventos de stats e historial).
 */
require_once __DIR__ . '/_guard.php';
$guard = bg_action_bootstrap(__FILE__, ['blog_posts.eliminar'], ['POST']);
if (!$guard['ok']) {
    return bg_action_out($guard);
}

$id = (int)($_POST['id'] ?? 0);
$p  = $id ? bg_post($id) : null;
if (!$p) {
    return bg_action_out(['ok' => false, 'msg' => 'El post no existe.', 'type' => 'error']);
}

$pdo->prepare('DELETE FROM blog_post_tags WHERE post_id = ?')->execute([$id]);
$pdo->prepare('DELETE FROM blog_events WHERE post_id = ?')->execute([$id]);
$pdo->prepare('DELETE FROM blog_post_history WHERE post_id = ?')->execute([$id]);
$pdo->prepare('DELETE FROM blog_posts WHERE id = ?')->execute([$id]);

return bg_action_out(['ok' => true, 'msg' => 'Post «' . (string)$p['title'] . '» eliminado.', 'type' => 'success']);
