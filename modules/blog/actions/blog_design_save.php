<?php
/**
 * BLOG · blog_design_save — guarda tema (theme_json) y estructura (layout_json)
 * del blog. El render público lee esta config viva: los cambios se publican
 * al instante en la web donde esté embebido el blog.
 */
require_once __DIR__ . '/_guard.php';
$g = bg_action_bootstrap(__FILE__, ['blog_panel.gestionar'], ['POST']);
if (!$g["ok"]) return bg_action_out($g);

/** @var PDO $pdo */
$pdo = $GLOBALS['pdo'];

$id   = (int)($_POST['blog_id'] ?? ($_GET['blog_id'] ?? 0));
$blog = $id > 0 ? bg_blog($id) : null;
if (!$blog) {
    return bg_action_out(['ok' => false, 'msg' => 'El blog no existe.', 'type' => 'error']);
}

// ── THEME ────────────────────────────────────────────────────────────────────
$theme = bg_theme($blog);
$theme['mode'] = ($_POST['theme_mode'] ?? 'auto') === 'manual' ? 'manual' : 'auto';

foreach (['primary', 'secondary', 'bg', 'surface', 'text', 'muted'] as $ck) {
    $hex = bg_color_to_hex((string)($_POST['theme_' . $ck] ?? ''));
    if ($hex !== '') $theme[$ck] = $hex;
}
foreach (['font_head', 'font_body'] as $fk) {
    $f = trim((string)($_POST['theme_' . $fk] ?? ''));
    if ($f !== '') {
        // Solo nombres de fuente razonables (sin comillas raras ni CSS inyectado)
        $f = preg_replace('/[^A-Za-z0-9 \-_,]/', '', $f) ?: 'inherit';
        $theme[$fk] = $f;
    }
}
// ── Fondo avanzado: tipo, degradado, imagen y overlay ───────────────────────
$bgType = (string)($_POST['theme_bg_type'] ?? '');
if (in_array($bgType, ['color', 'gradient', 'image'], true)) $theme['bg_type'] = $bgType;

$c2 = bg_color_to_hex((string)($_POST['theme_bg_color2'] ?? ''));
if ($c2 !== '' || isset($_POST['theme_bg_color2'])) $theme['bg_color2'] = $c2;

$dir = (string)($_POST['theme_bg_grad_dir'] ?? '');
if (in_array($dir, ['180deg', '90deg', '135deg', '45deg', 'radial'], true)) $theme['bg_grad_dir'] = $dir;

if (isset($_POST['theme_bg_image'])) {
    $img = trim((string)$_POST['theme_bg_image']);
    // Solo URLs http(s) o ficheros de nuestro storage
    if ($img === '' || preg_match('#^https?://#i', $img) || preg_match('#^(?:storage/)?uploads/[A-Za-z0-9._-]+$#', $img)) {
        $theme['bg_image'] = $img;
    }
}
if (isset($_POST['theme_bg_overlay'])) {
    $theme['bg_overlay'] = max(0, min(85, (int)$_POST['theme_bg_overlay']));
}

// ── Banner de cabecera (imagen propia detrás del título de portada) ────────
if (isset($_POST['theme_header_image'])) {
    $himg = trim((string)$_POST['theme_header_image']);
    if ($himg === '' || preg_match('#^https?://#i', $himg) || preg_match('#^(?:storage/)?uploads/[A-Za-z0-9._-]+$#', $himg)) {
        $theme['header_image'] = $himg;
    }
}
$hEffect = (string)($_POST['theme_header_effect'] ?? '');
if (in_array($hEffect, ['none', 'dark', 'gradient', 'blur', 'zoom', 'grain'], true)) $theme['header_effect'] = $hEffect;

$hHeight = (string)($_POST['theme_header_height'] ?? '');
if (in_array($hHeight, ['sm', 'md', 'lg'], true)) $theme['header_height'] = $hHeight;

$radius = trim((string)($_POST['theme_radius'] ?? ''));
if (preg_match('/^\d{1,3}px$/', $radius)) {
    $theme['radius'] = $radius;
} elseif (preg_match('/^\d{1,3}$/', $radius)) {
    $theme['radius'] = $radius . 'px';
}

// ── LAYOUT ───────────────────────────────────────────────────────────────────
$layout = bg_layout($blog);
$layout['cover_title']    = trim((string)($_POST['cover_title'] ?? ''));
$layout['cover_subtitle'] = trim((string)($_POST['cover_subtitle'] ?? ''));

foreach (['show_cover_header', 'show_categories_nav', 'show_excerpt', 'show_hashtags',
          'show_author', 'show_date', 'show_likes', 'show_share', 'show_views'] as $bk) {
    if (isset($_POST[$bk])) $layout[$bk] = (bool)(int)$_POST[$bk];
}

$chWhitelist = ['whatsapp', 'facebook', 'twitter', 'email', 'copy'];
$channels = array_values(array_intersect($chWhitelist, (array)($_POST['share_channels'] ?? [])));
$layout['share_channels'] = $channels;

$layout['card_style']     = ($_POST['card_style'] ?? 'grid') === 'list' ? 'list' : 'grid';
$cardSize = (string)($_POST['card_size'] ?? '');
if (in_array($cardSize, ['sm', 'md', 'lg'], true)) $layout['card_size'] = $cardSize;
$layout['posts_per_page'] = min(50, max(1, (int)($_POST['posts_per_page'] ?? 9)));

// Bloques personalizados (header/footer): whitelist de tipo + texto plano
$parseBlocks = function (string $raw): array {
    $out = [];
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) return $out;
    foreach ($decoded as $b) {
        if (!is_array($b)) continue;
        $type = in_array(($b['type'] ?? ''), ['heading', 'text', 'divider'], true) ? $b['type'] : null;
        if ($type === null) continue;
        $out[] = ['type' => $type, 'text' => mb_substr(trim((string)($b['text'] ?? '')), 0, 500)];
    }
    return array_slice($out, 0, 12);
};
$layout['header_blocks'] = $parseBlocks((string)($_POST['header_blocks'] ?? '[]'));
$layout['footer_blocks'] = $parseBlocks((string)($_POST['footer_blocks'] ?? '[]'));

$pdo->prepare("UPDATE blog_blogs SET theme_json = ?, layout_json = ?, updated_at = " . bg_sql_now($pdo) . " WHERE id = ?")
    ->execute([
        json_encode($theme, JSON_UNESCAPED_UNICODE),
        json_encode($layout, JSON_UNESCAPED_UNICODE),
        $id,
    ]);

if (!empty($_SERVER['HTTP_HX_REQUEST'])) {
    header('HX-Location: ' . json_encode([
        'path'   => 'router.php?view=blog_design&blog_id=' . $id . '&saved=1',
        'target' => '#main-content',
        'swap'   => 'innerHTML',
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    return;
}
return bg_action_out(['ok' => true, 'msg' => 'Diseño y estructura guardados. Los cambios ya están publicados.', 'type' => 'success']);
