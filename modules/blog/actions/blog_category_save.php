<?php
/**
 * BLOG · blog_category_save — crear / editar categoría.
 * POST {blog_id?, id?, name, description?, color?}. blog_id llega por GET
 * de la vista si no viene en el body.
 */
require_once __DIR__ . '/_guard.php';
$guard = bg_action_bootstrap(__FILE__, ['blog_taxonomia.crear', 'blog_taxonomia.editar'], ['POST']);
if (!$guard['ok']) {
    return bg_action_out($guard);
}

$id     = (int)($_POST['id'] ?? 0);
$blogId = (int)($_POST['blog_id'] ?? ($_GET['blog_id'] ?? 0));
$name   = trim((string)($_POST['name'] ?? ''));
$desc   = trim((string)($_POST['description'] ?? ''));
$color  = trim((string)($_POST['color'] ?? ''));
if ($color !== '' && !preg_match('/^#[0-9a-fA-F]{6}$/', $color)) $color = '';

if ($name === '') {
    return bg_action_out(['ok' => false, 'msg' => 'El nombre de la categoría es obligatorio.', 'type' => 'error']);
}

if ($id > 0) {
    $st = $pdo->prepare('SELECT blog_id FROM blog_categories WHERE id = ?');
    $st->execute([$id]);
    $catBlog = (int)$st->fetchColumn();
    if (!$catBlog) {
        return bg_action_out(['ok' => false, 'msg' => 'La categoría no existe.', 'type' => 'error']);
    }
    $pdo->prepare('UPDATE blog_categories SET name = ?, description = ?, color = ? WHERE id = ?')
        ->execute([$name, $desc !== '' ? $desc : null, $color !== '' ? $color : null, $id]);
    return bg_action_out(['ok' => true, 'id' => $id, 'msg' => 'Categoría actualizada.', 'type' => 'success']);
}

if (!$blogId || !bg_blog($blogId)) {
    return bg_action_out(['ok' => false, 'msg' => 'Blog no encontrado.', 'type' => 'error']);
}
$st = $pdo->prepare('SELECT id FROM blog_categories WHERE blog_id = ? AND name = ?');
$st->execute([$blogId, $name]);
if ($st->fetchColumn()) {
    return bg_action_out(['ok' => false, 'msg' => 'Ya existe una categoría con ese nombre.', 'type' => 'error']);
}
$pdo->prepare('INSERT INTO blog_categories (blog_id, name, description, color) VALUES (?, ?, ?, ?)')
    ->execute([$blogId, $name, $desc !== '' ? $desc : null, $color !== '' ? $color : null]);

return bg_action_out(['ok' => true, 'id' => (int)$pdo->lastInsertId(), 'msg' => 'Categoría creada.', 'type' => 'success']);
