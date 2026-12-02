<?php
/**
 * BLOG · blog_apply_template — aplica una plantilla de diseño predefinida
 * (blog/includes/templates.php) sobre el tema/estructura del blog. Solo
 * sobrescribe lo que la plantilla define (colores, fuentes, fondo, radio,
 * estilo de tarjeta); el resto de la configuración de contenido se conserva.
 */
require_once __DIR__ . '/_guard.php';
$g = bg_action_bootstrap(__FILE__, ['blog_panel.gestionar'], ['POST']);
if (!$g["ok"]) return bg_action_out($g);

/** @var PDO $pdo */
$pdo = $GLOBALS['pdo'];
require_once __DIR__ . '/../includes/templates.php';

$id  = (int)($_POST['blog_id'] ?? ($_GET['blog_id'] ?? 0));
$key = (string)($_POST['template'] ?? '');

$blog = $id > 0 ? bg_blog($id) : null;
if (!$blog) {
    return bg_action_out(['ok' => false, 'msg' => 'El blog no existe.', 'type' => 'error']);
}

$applied = bg_apply_template($blog, $key);
if (!$applied) {
    return bg_action_out(['ok' => false, 'msg' => 'Esa plantilla no existe.', 'type' => 'error']);
}

$pdo->prepare("UPDATE blog_blogs SET theme_json = ?, layout_json = ?, updated_at = " . bg_sql_now($pdo) . " WHERE id = ?")
    ->execute([
        json_encode($applied['theme'], JSON_UNESCAPED_UNICODE),
        json_encode($applied['layout'], JSON_UNESCAPED_UNICODE),
        $id,
    ]);

$tpl = bg_template($key);

if (!empty($_SERVER['HTTP_HX_REQUEST'])) {
    header('HX-Location: ' . json_encode([
        'path'   => 'router.php?view=blog_design&blog_id=' . $id . '&saved=1&template=1',
        'target' => '#main-content',
        'swap'   => 'innerHTML',
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    return;
}
return bg_action_out(['ok' => true, 'msg' => 'Plantilla «' . (string)($tpl['name'] ?? $key) . '» aplicada. Ya puedes afinarla en Diseño.', 'type' => 'success']);
