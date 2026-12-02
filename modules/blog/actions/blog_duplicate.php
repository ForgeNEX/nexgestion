<?php
/**
 * BLOG · blog_duplicate — copia un blog con su configuración (tema + layout),
 * categorías, tags y posts. El clon recibe token NUEVO; los posts se copian
 * como borrador con contadores a cero, remapeando category_id y post_tags.
 */
require_once __DIR__ . '/_guard.php';
$g = bg_action_bootstrap(__FILE__, ['blog_panel.crear'], ['POST']);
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
    $st = $pdo->prepare('INSERT INTO blog_blogs (name, site_url, description, status, embed_token, theme_json, layout_json) VALUES (?, ?, ?, ?, ?, ?, ?)');
    $st->execute([
        $blog['name'] . ' (copia)',
        $blog['site_url'],
        $blog['description'],
        'inactive',
        bg_token(),
        $blog['theme_json'],
        $blog['layout_json'],
    ]);
    $newId = (int)$pdo->lastInsertId();

    // Categorías (mapa id viejo → id nuevo)
    $catMap = [];
    $cats = $pdo->prepare('SELECT * FROM blog_categories WHERE blog_id = ?');
    $cats->execute([$id]);
    foreach ($cats->fetchAll(PDO::FETCH_ASSOC) as $c) {
        $pdo->prepare('INSERT INTO blog_categories (blog_id, name, description, color) VALUES (?, ?, ?, ?)')
            ->execute([$newId, $c['name'], $c['description'], $c['color']]);
        $catMap[(int)$c['id']] = (int)$pdo->lastInsertId();
    }

    // Tags (mapa id viejo → id nuevo)
    $tagMap = [];
    $tags = $pdo->prepare('SELECT * FROM blog_tags WHERE blog_id = ?');
    $tags->execute([$id]);
    foreach ($tags->fetchAll(PDO::FETCH_ASSOC) as $t) {
        $pdo->prepare('INSERT INTO blog_tags (blog_id, name) VALUES (?, ?)')->execute([$newId, $t['name']]);
        $tagMap[(int)$t['id']] = (int)$pdo->lastInsertId();
    }

    // Posts como borrador, contadores a 0, remapeando categoría y tags
    $posts = $pdo->prepare('SELECT * FROM blog_posts WHERE blog_id = ?');
    $posts->execute([$id]);
    foreach ($posts->fetchAll(PDO::FETCH_ASSOC) as $p) {
        $newCat = $p['category_id'] !== null ? ($catMap[(int)$p['category_id']] ?? null) : null;
        $pdo->prepare('INSERT INTO blog_posts (blog_id, title, slug, cover_image, gallery_json, content_html, excerpt, hashtags, category_id, author, status, publish_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([
                $newId, $p['title'],
                bg_unique_slug($newId, (string)$p['slug']),
                $p['cover_image'], $p['gallery_json'], $p['content_html'],
                $p['excerpt'], $p['hashtags'], $newCat, $p['author'],
                'draft', null,
            ]);
        $newPostId = (int)$pdo->lastInsertId();
        $pt = $pdo->prepare('SELECT tag_id FROM blog_post_tags WHERE post_id = ?');
        $pt->execute([(int)$p['id']]);
        foreach ($pt->fetchAll(PDO::FETCH_COLUMN) as $oldTag) {
            if (isset($tagMap[(int)$oldTag])) {
                $pdo->prepare(bg_sql_insert_ignore($pdo) . ' INTO blog_post_tags (post_id, tag_id) VALUES (?, ?)')
                    ->execute([$newPostId, $tagMap[(int)$oldTag]]);
            }
        }
    }
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    error_log('[blog_duplicate] ' . $e->getMessage());
    return bg_action_out(['ok' => false, 'msg' => 'No se pudo duplicar el blog.', 'type' => 'error']);
}

return bg_action_out(['ok' => true, 'msg' => 'Blog duplicado como «' . $blog['name'] . ' (copia)» (inactivo, posts en borrador).', 'type' => 'success', 'id' => $newId]);
