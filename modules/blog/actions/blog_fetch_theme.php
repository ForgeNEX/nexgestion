<?php
/**
 * BLOG · blog_fetch_theme — analiza la web destino del blog y guarda el tema
 * extraído (colores dominantes, tipografías y fondo) sobre el tema actual.
 */
require_once __DIR__ . '/_guard.php';
$g = bg_action_bootstrap(__FILE__, ['blog_panel.gestionar'], ['POST']);
if (!$g["ok"]) return bg_action_out($g);

/** @var PDO $pdo */
$pdo = $GLOBALS['pdo'];

$id   = (int)($_POST['blog_id'] ?? ($_GET['blog_id'] ?? 0));
$blog = $id > 0 ? bg_blog($id) : null;
if (!$blog) {
    return bg_action_out(['ok' => false, 'error' => 'El blog no existe.']);
}

$siteUrl = trim((string)($_POST['site_url'] ?? '')) ?: trim((string)$blog['site_url']);
if ($siteUrl === '') {
    return bg_action_out(['ok' => false, 'error' => 'El blog no tiene URL de web destino. Añádela primero en Editar.']);
}
if (!preg_match('#^https?://#i', $siteUrl)) {
    $siteUrl = 'https://' . $siteUrl;
}

$fetched = bg_fetch_site_theme($siteUrl);
if (!$fetched) {
    return bg_action_out(['ok' => false, 'error' => 'No se pudo analizar la web destino. Comprueba que la URL es accesible o define los colores en modo manual.']);
}

$theme = array_merge(bg_theme($blog), $fetched);
$pdo->prepare("UPDATE blog_blogs SET theme_json = ?, updated_at = " . bg_sql_now($pdo) . " WHERE id = ?")
    ->execute([json_encode($theme, JSON_UNESCAPED_UNICODE), $id]);

return bg_action_out(['ok' => true, 'msg' => 'Tema extraído de la web destino.', 'theme' => $theme]);
