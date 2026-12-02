<?php
/**
 * BLOG · blog_post_duplicate — copia un post como borrador «(copia)»,
 * con slug único, contadores a cero y los mismos tags.
 */
require_once __DIR__ . '/_guard.php';
$guard = bg_action_bootstrap(__FILE__, ['blog_posts.crear'], ['POST']);
if (!$guard['ok']) {
    return bg_action_out($guard);
}

$id = (int)($_POST['id'] ?? 0);
$p  = $id ? bg_post($id) : null;
if (!$p) {
    return bg_action_out(['ok' => false, 'msg' => 'El post no existe.', 'type' => 'error']);
}

$blogId = (int)$p['blog_id'];
$title  = (string)$p['title'] . ' (copia)';

$pdo->prepare('INSERT INTO blog_posts (blog_id, title, slug, cover_image, gallery_json, content_html, excerpt,
                                       hashtags, category_id, author, status, publish_at)
               VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'draft\', NULL)')
    ->execute([
        $blogId,
        $title,
        bg_unique_slug($blogId, $title),
        $p['cover_image'],
        $p['gallery_json'],
        $p['content_html'],
        $p['excerpt'],
        $p['hashtags'],
        $p['category_id'],
        $p['author'],
    ]);
$newId = (int)$pdo->lastInsertId();

$pdo->prepare(bg_sql_insert_ignore($pdo) . ' INTO blog_post_tags (post_id, tag_id)
               SELECT ?, tag_id FROM blog_post_tags WHERE post_id = ?')->execute([$newId, $id]);

bg_post_history($newId, 'Creado como copia de «' . (string)$p['title'] . '»');

return bg_action_out(['ok' => true, 'id' => $newId, 'msg' => 'Post duplicado como borrador.', 'type' => 'success']);
