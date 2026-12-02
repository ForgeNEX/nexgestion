<?php
/**
 * BLOG · blog_save — crea o actualiza un blog (id opcional en POST).
 * Al crear: genera embed_token y layout por defecto; si hay site_url intenta
 * extraer el tema de la web destino (el fallo del scraping no bloquea).
 * Al editar: si cambia site_url y el tema sigue en modo auto, re-analiza.
 */
require_once __DIR__ . '/_guard.php';
$g = bg_action_bootstrap(__FILE__, ['blog_panel.crear', 'blog_panel.editar'], ['POST']);
if (!$g["ok"]) return bg_action_out($g);

/** @var PDO $pdo */
$pdo = $GLOBALS['pdo'];

$id          = (int)($_POST['id'] ?? 0);
$name        = trim((string)($_POST['name'] ?? ''));
$siteUrl     = trim((string)($_POST['site_url'] ?? ''));
$description = trim((string)($_POST['description'] ?? ''));
$status      = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';

if ($name === '') {
    return bg_action_out(['ok' => false, 'msg' => 'El nombre del blog es obligatorio.', 'type' => 'error']);
}
if ($siteUrl !== '' && !preg_match('#^https?://#i', $siteUrl)) {
    $siteUrl = 'https://' . $siteUrl;
}

if ($id > 0) {
    $blog = bg_blog($id);
    if (!$blog) {
        return bg_action_out(['ok' => false, 'msg' => 'El blog no existe.', 'type' => 'error']);
    }
    $themeJson = $blog['theme_json'];
    // Re-analizar tema solo si cambió la URL destino y el tema está en modo auto
    if ($siteUrl !== '' && $siteUrl !== (string)$blog['site_url']) {
        $theme = bg_theme($blog);
        if (($theme['mode'] ?? 'auto') === 'auto') {
            $fetched = bg_fetch_site_theme($siteUrl);
            if ($fetched) {
                $themeJson = json_encode(array_merge($theme, $fetched), JSON_UNESCAPED_UNICODE);
            }
        }
    }
    $st = $pdo->prepare("UPDATE blog_blogs SET name = ?, site_url = ?, description = ?, status = ?, theme_json = ?, updated_at = " . bg_sql_now($pdo) . " WHERE id = ?");
    $st->execute([$name, $siteUrl, $description, $status, $themeJson, $id]);
    return bg_action_out(['ok' => true, 'msg' => 'Blog actualizado.', 'type' => 'success', 'id' => $id]);
}

// ── Crear ────────────────────────────────────────────────────────────────────
$themeJson = null;
if ($siteUrl !== '') {
    $fetched = bg_fetch_site_theme($siteUrl);
    if ($fetched) {
        $themeJson = json_encode(array_merge(bg_theme_defaults(), $fetched), JSON_UNESCAPED_UNICODE);
    }
}
$st = $pdo->prepare('INSERT INTO blog_blogs (name, site_url, description, status, embed_token, theme_json, layout_json) VALUES (?, ?, ?, ?, ?, ?, ?)');
$st->execute([
    $name, $siteUrl, $description, $status,
    bg_token(),
    $themeJson,
    json_encode(bg_layout_defaults(), JSON_UNESCAPED_UNICODE),
]);
$newId = (int)$pdo->lastInsertId();

$msg = 'Blog creado.';
if ($siteUrl !== '') {
    $msg .= $themeJson !== null
        ? ' Tema extraído de la web destino.'
        : ' No se pudo analizar la web destino (podrás reintentarlo en Diseño).';
}
return bg_action_out(['ok' => true, 'msg' => $msg, 'type' => 'success', 'id' => $newId]);
