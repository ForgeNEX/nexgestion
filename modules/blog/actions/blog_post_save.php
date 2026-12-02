<?php
/**
 * BLOG · blog_post_save — crear / editar post.
 *  - Éxito HTMX  → HX-Redirect al listado de posts (&saved=1) y salir.
 *  - Éxito fetch → array {ok:true,id}.
 *  - Error       → array {ok:false, errors, old} y el router re-renderiza
 *                  blog_post_form con los errores inline.
 */
require_once __DIR__ . '/_guard.php';

$id    = (int)($_POST['id'] ?? 0);
$guard = bg_action_bootstrap(__FILE__, [$id > 0 ? 'blog_posts.editar' : 'blog_posts.crear'], ['POST']);
if (!$guard['ok']) {
    return bg_action_out($guard);
}

$blogId = (int)($_POST['blog_id'] ?? ($_GET['blog_id'] ?? 0));
$blog   = $blogId ? bg_blog($blogId) : null;
if (!$blog) {
    return bg_action_out(['ok' => false, 'msg' => 'Blog no encontrado.', 'type' => 'error']);
}

$before = null;
if ($id > 0) {
    $before = bg_post($id);
    if (!$before || (int)$before['blog_id'] !== $blogId) {
        return bg_action_out(['ok' => false, 'msg' => 'Post no encontrado.', 'type' => 'error']);
    }
}

$errors = [];
$in = fn(string $k) => trim((string)($_POST[$k] ?? ''));

// ── Título y slug (el título es opcional: puede venir del sitio destino) ────
$title   = $in('title');
$slugRaw = $in('slug') !== '' ? $in('slug') : $title;
$slug    = bg_unique_slug($blogId, $slugRaw, $id);

// ── Qué se muestra en la web pública (checkbox + hidden: el checkbox, si va
// marcado, viaja detrás del hidden y gana; sin ninguno de los dos → mostrar) ─
$showTitle    = !isset($_POST['show_title'])    || $in('show_title')    !== '0';
$showExcerpt  = !isset($_POST['show_excerpt'])  || $in('show_excerpt')  !== '0';
$showHashtags = !isset($_POST['show_hashtags']) || $in('show_hashtags') !== '0';

// ── Estado y fecha de publicación (save_mode manda sobre el select) ─────────
$status = $in('status');
if (!in_array($status, ['draft', 'scheduled', 'published'], true)) $status = 'draft';
$saveMode = $in('save_mode');
if ($saveMode === 'draft')    $status = 'draft';
if ($saveMode === 'publish')  $status = 'published';
if ($saveMode === 'schedule') $status = 'scheduled';

$publishAt = $in('publish_at');
if ($publishAt !== '') {
    $ts = strtotime($publishAt);
    $publishAt = $ts ? date('Y-m-d H:i:s', $ts) : '';
}
if ($status === 'scheduled' && $publishAt === '') {
    $errors['publish_at'] = 'La fecha de publicación es obligatoria para programar el post.';
}
// Regla del blog: «Publicado» significa SIEMPRE visible ya, sin excepción.
// El popover de «Programar» comparte el mismo campo publish_at del formulario;
// si se había tocado esa fecha (aunque fuera sin querer, sin llegar a pulsar
// «Programar publicación») y luego se guarda con «Publicar ahora» o «Guardar
// cambios», el post quedaba con status=published pero una fecha futura —
// en el CRM se veía como publicado, pero no aparecía en la web hasta esa
// hora. Se normaliza aquí: published nunca puede llevar fecha futura.
if ($status === 'published' && ($publishAt === '' || strtotime($publishAt) > time())) {
    $publishAt = date('Y-m-d H:i:s');
}

// ── Imagen destacada: archivo subido > URL ──────────────────────────────────
// Si el archivo se rechaza (formato no admitido, tamaño excesivo, fallo al guardar…) se
// bloquea el guardado con el motivo concreto: antes se guardaba igual SIN
// imagen y el usuario no se enteraba de por qué no aparecía.
$coverImage = $before ? (string)($before['cover_image'] ?? '') : '';
$coverErr   = null;
$uploaded   = bg_save_upload('cover_file', $coverErr);
if ($uploaded !== null) {
    $coverImage = $uploaded;
} elseif ($coverErr !== null) {
    $errors['cover_file'] = $coverErr;
} elseif ($in('cover_mode') !== 'file') {
    $coverImage = $in('cover_url');
}

// ── Galería (JSON array de strings) ─────────────────────────────────────────
$gallery = json_decode((string)($_POST['gallery_json'] ?? '[]'), true);
if (!is_array($gallery)) $gallery = [];
$gallery = array_values(array_filter(array_map(fn($g) => trim((string)$g), $gallery), fn($g) => $g !== ''));

// ── Contenido, extracto, hashtags, categoría, autor ─────────────────────────
$contentHtml = trim((string)($_POST['content_html'] ?? ''));
$excerpt     = $in('excerpt');
$hashtags    = implode(' ', bg_hashtags_parse($in('hashtags')));

$categoryId = (int)($_POST['category_id'] ?? 0) ?: null;
$newCat     = $in('new_category');
if ($newCat !== '') {
    $st = $pdo->prepare('SELECT id FROM blog_categories WHERE blog_id = ? AND name = ?');
    $st->execute([$blogId, $newCat]);
    $categoryId = (int)$st->fetchColumn();
    if (!$categoryId) {
        $pdo->prepare('INSERT INTO blog_categories (blog_id, name) VALUES (?, ?)')->execute([$blogId, $newCat]);
        $categoryId = (int)$pdo->lastInsertId();
    }
}
if ($categoryId) {
    $st = $pdo->prepare('SELECT id FROM blog_categories WHERE id = ? AND blog_id = ?');
    $st->execute([$categoryId, $blogId]);
    if (!$st->fetchColumn()) $categoryId = null;
}

$author = $in('author');

if ($errors) {
    return bg_action_out(['ok' => false, 'errors' => $errors, 'old' => $_POST,
            'msg' => 'Revisa los campos marcados: hay ' . count($errors) . ' error(es).', 'type' => 'error']);
}

$data = [
    'title'        => $title,
    'slug'         => $slug,
    'cover_image'  => $coverImage !== '' ? $coverImage : null,
    'gallery_json' => $gallery ? json_encode($gallery, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
    'content_html' => $contentHtml !== '' ? $contentHtml : null,
    'excerpt'      => $excerpt !== '' ? $excerpt : null,
    'hashtags'     => $hashtags !== '' ? $hashtags : null,
    'show_title'   => $showTitle    ? 1 : 0,
    'show_excerpt' => $showExcerpt  ? 1 : 0,
    'show_hashtags'=> $showHashtags ? 1 : 0,
    'category_id'  => $categoryId,
    'author'       => $author !== '' ? $author : null,
    'status'       => $status,
    'publish_at'   => $publishAt !== '' ? $publishAt : null,
];

// Escritura en BD envuelta: si algo falla (columna, permiso, disco), el usuario
// ve un error legible en vez de un 500 mudo que HTMX no muestra («no se guarda»).
try {
    if ($id > 0) {
        $sets = implode(', ', array_map(fn($k) => "$k = ?", array_keys($data)));
        $pdo->prepare("UPDATE blog_posts SET {$sets}, updated_at = " . bg_sql_now($pdo) . " WHERE id = ?")
            ->execute([...array_values($data), $id]);
        $newId = $id;

        // Historial: resumen de campos cambiados
        $changed = [];
        $labels  = ['title' => 'título', 'slug' => 'slug', 'cover_image' => 'imagen', 'gallery_json' => 'galería',
                    'content_html' => 'contenido', 'excerpt' => 'extracto', 'hashtags' => 'hashtags',
                    'show_title' => 'mostrar título', 'show_excerpt' => 'mostrar extracto', 'show_hashtags' => 'mostrar hashtags',
                    'category_id' => 'categoría', 'author' => 'autor', 'status' => 'estado', 'publish_at' => 'fecha de publicación'];
        foreach ($data as $k => $v) {
            $prev = $before[$k] ?? null;
            if ((string)$prev !== (string)$v) $changed[] = $labels[$k] ?? $k;
        }
        bg_post_history($newId, $changed ? 'Editado: ' . implode(', ', $changed) : 'Guardado sin cambios');
    } else {
        $data['blog_id'] = $blogId;
        $cols = implode(', ', array_keys($data));
        $ph   = implode(', ', array_fill(0, count($data), '?'));
        $pdo->prepare("INSERT INTO blog_posts ({$cols}) VALUES ({$ph})")->execute(array_values($data));
        $newId = (int)$pdo->lastInsertId();
        bg_post_history($newId, 'Creado' . ($status === 'published' ? ' y publicado' : ($status === 'scheduled' ? ' y programado' : ' como borrador')));
    }

    // ── Tags: sincronizar tag_ids[] + new_tags ──────────────────────────────
    $tagIds = array_values(array_unique(array_map('intval', (array)($_POST['tag_ids'] ?? []))));
    foreach (array_filter(array_map('trim', explode(',', $in('new_tags')))) as $tName) {
        $st = $pdo->prepare('SELECT id FROM blog_tags WHERE blog_id = ? AND name = ?');
        $st->execute([$blogId, $tName]);
        $tId = (int)$st->fetchColumn();
        if (!$tId) {
            $pdo->prepare('INSERT INTO blog_tags (blog_id, name) VALUES (?, ?)')->execute([$blogId, $tName]);
            $tId = (int)$pdo->lastInsertId();
        }
        $tagIds[] = $tId;
    }
    $pdo->prepare('DELETE FROM blog_post_tags WHERE post_id = ?')->execute([$newId]);
    if ($tagIds) {
        $insTag = $pdo->prepare(bg_sql_insert_ignore($pdo) . ' INTO blog_post_tags (post_id, tag_id) VALUES (?, ?)');
        $chk    = $pdo->prepare('SELECT id FROM blog_tags WHERE id = ? AND blog_id = ?');
        foreach ($tagIds as $tId) {
            $chk->execute([$tId, $blogId]);
            if ($chk->fetchColumn()) $insTag->execute([$newId, $tId]);
        }
    }
} catch (Throwable $e) {
    error_log('[blog post_save] ' . $e->getMessage());
    return bg_action_out(['ok' => false, 'errors' => ['general' => 'No se pudo guardar el post en la base de datos.'],
            'old' => $_POST, 'msg' => 'No se pudo guardar: ' . $e->getMessage(), 'type' => 'error']);
}

// Éxito. HTMX: navegamos al listado con HX-Location (swap AJAX dentro del shell,
// NO recarga de página completa como HX-Redirect, que en el CRM real cargaba una
// vista «pelada» y parecía que no se había guardado). fetch/ajax: JSON.
$statusMsg = $saveMode === 'keep' ? 'Cambios guardados.'
           : ($status === 'published' ? 'Post publicado correctamente.'
           : ($status === 'scheduled' ? 'Post programado correctamente.' : 'Borrador guardado.'));
if (!empty($_SERVER['HTTP_HX_REQUEST'])) {
    header('HX-Location: ' . json_encode([
        'path'   => 'router.php?view=blog_posts&blog_id=' . $blogId . '&saved=' . rawurlencode($status),
        'target' => '#main-content',
        'swap'   => 'innerHTML',
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    return; // cuerpo vacío → el router hace exit
}
return bg_action_out(['ok' => true, 'id' => $newId, 'status' => $status, 'msg' => $statusMsg]);
