<?php
/**
 * BLOG · blog_tag_save — crear (o renombrar) un tag.
 * POST {blog_id?, id?, name}.
 */
require_once __DIR__ . '/_guard.php';
$guard = bg_action_bootstrap(__FILE__, ['blog_taxonomia.crear', 'blog_taxonomia.editar'], ['POST']);
if (!$guard['ok']) {
    return bg_action_out($guard);
}

$id     = (int)($_POST['id'] ?? 0);
$blogId = (int)($_POST['blog_id'] ?? ($_GET['blog_id'] ?? 0));
$name   = trim((string)($_POST['name'] ?? ''));

if ($name === '') {
    return bg_action_out(['ok' => false, 'msg' => 'El nombre del tag es obligatorio.', 'type' => 'error']);
}

if ($id > 0) {
    $st = $pdo->prepare('SELECT blog_id FROM blog_tags WHERE id = ?');
    $st->execute([$id]);
    if (!(int)$st->fetchColumn()) {
        return bg_action_out(['ok' => false, 'msg' => 'El tag no existe.', 'type' => 'error']);
    }
    $pdo->prepare('UPDATE blog_tags SET name = ? WHERE id = ?')->execute([$name, $id]);
    return bg_action_out(['ok' => true, 'id' => $id, 'msg' => 'Tag actualizado.', 'type' => 'success']);
}

if (!$blogId || !bg_blog($blogId)) {
    return bg_action_out(['ok' => false, 'msg' => 'Blog no encontrado.', 'type' => 'error']);
}
$st = $pdo->prepare('SELECT id FROM blog_tags WHERE blog_id = ? AND name = ?');
$st->execute([$blogId, $name]);
if ($st->fetchColumn()) {
    return bg_action_out(['ok' => false, 'msg' => 'Ya existe un tag con ese nombre.', 'type' => 'error']);
}
$pdo->prepare('INSERT INTO blog_tags (blog_id, name) VALUES (?, ?)')->execute([$blogId, $name]);

return bg_action_out(['ok' => true, 'id' => (int)$pdo->lastInsertId(), 'msg' => 'Tag creado.', 'type' => 'success']);
