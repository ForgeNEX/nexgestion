<?php
/**
 * BLOG · blog_delete — elimina un blog y TODO su contenido asociado
 * (posts, categorías, tags, relaciones, eventos e historial).
 */
require_once __DIR__ . '/_guard.php';
$g = bg_action_bootstrap(__FILE__, ['blog_panel.eliminar'], ['POST']);
if (!$g["ok"]) return bg_action_out($g);

/** @var PDO $pdo */
$pdo = $GLOBALS['pdo'];

$id   = (int)($_POST['id'] ?? 0);
$blog = $id > 0 ? bg_blog($id) : null;
if (!$blog) {
    return bg_action_out(['ok' => false, 'msg' => 'El blog no existe.', 'type' => 'error']);
}

$pdo->beginTransaction();
try {
    $postIds = $pdo->prepare('SELECT id FROM blog_posts WHERE blog_id = ?');
    $postIds->execute([$id]);
    $postIds = $postIds->fetchAll(PDO::FETCH_COLUMN);

    if ($postIds) {
        $in = implode(',', array_map('intval', $postIds));
        $pdo->exec("DELETE FROM blog_post_tags WHERE post_id IN ($in)");
        $pdo->exec("DELETE FROM blog_post_history WHERE post_id IN ($in)");
    }
    foreach (['blog_events', 'blog_posts', 'blog_categories', 'blog_tags'] as $t) {
        $pdo->prepare("DELETE FROM $t WHERE blog_id = ?")->execute([$id]);
    }
    $pdo->prepare('DELETE FROM blog_blogs WHERE id = ?')->execute([$id]);
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    error_log('[blog_delete] ' . $e->getMessage());
    return bg_action_out(['ok' => false, 'msg' => 'No se pudo eliminar el blog.', 'type' => 'error']);
}

return bg_action_out(['ok' => true, 'msg' => 'Blog «' . $blog['name'] . '» eliminado.', 'type' => 'success']);
