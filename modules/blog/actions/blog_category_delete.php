<?php
/**
 * BLOG · blog_category_delete — elimina una categoría; los posts
 * asociados quedan sin categoría.
 */
require_once __DIR__ . '/_guard.php';
$guard = bg_action_bootstrap(__FILE__, ['blog_taxonomia.eliminar'], ['POST']);
if (!$guard['ok']) {
    return bg_action_out($guard);
}

$id = (int)($_POST['id'] ?? 0);
$st = $pdo->prepare('SELECT * FROM blog_categories WHERE id = ?');
$st->execute([$id]);
$cat = $st->fetch(PDO::FETCH_ASSOC);
if (!$cat) {
    return bg_action_out(['ok' => false, 'msg' => 'La categoría no existe.', 'type' => 'error']);
}

$pdo->prepare('UPDATE blog_posts SET category_id = NULL WHERE category_id = ?')->execute([$id]);
$pdo->prepare('DELETE FROM blog_categories WHERE id = ?')->execute([$id]);

return bg_action_out(['ok' => true, 'msg' => 'Categoría «' . (string)$cat['name'] . '» eliminada.', 'type' => 'success']);
