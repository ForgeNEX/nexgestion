<?php
/**
 * BLOG · blog_tag_delete — elimina un tag y sus asociaciones con posts.
 */
require_once __DIR__ . '/_guard.php';
$guard = bg_action_bootstrap(__FILE__, ['blog_taxonomia.eliminar'], ['POST']);
if (!$guard['ok']) {
    return bg_action_out($guard);
}

$id = (int)($_POST['id'] ?? 0);
$st = $pdo->prepare('SELECT * FROM blog_tags WHERE id = ?');
$st->execute([$id]);
$tag = $st->fetch(PDO::FETCH_ASSOC);
if (!$tag) {
    return bg_action_out(['ok' => false, 'msg' => 'El tag no existe.', 'type' => 'error']);
}

$pdo->prepare('DELETE FROM blog_post_tags WHERE tag_id = ?')->execute([$id]);
$pdo->prepare('DELETE FROM blog_tags WHERE id = ?')->execute([$id]);

return bg_action_out(['ok' => true, 'msg' => 'Tag «' . (string)$tag['name'] . '» eliminado.', 'type' => 'success']);
