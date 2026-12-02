<?php
declare(strict_types=1);

$root = dirname(__DIR__, 3);
$view = (string) file_get_contents(__DIR__ . '/../views/post_form.php');
$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) $failures[] = $message;
};

require_once $root . '/helpers.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/ui.php';

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$GLOBALS['pdo'] = $pdo;
$assert(bg_ensure_schema($pdo), 'El esquema SQLite de Blog se prepara para el render contractual.');
$pdo->exec("INSERT INTO blog_blogs (id, name, status, embed_token) VALUES (1, 'Blog editor', 'active', 'post-form-token')");
$pdo->exec("INSERT INTO blog_categories (id, blog_id, name) VALUES (3, 1, 'Guías')");
$pdo->exec("INSERT INTO blog_tags (id, blog_id, name) VALUES (7, 1, 'Mascotas')");
$_GET = ['blog_id' => '1'];
$module_action_result = null;
ob_start();
include __DIR__ . '/../views/post_form.php';
$rendered = (string) ob_get_clean();

$assert(substr_count($rendered, 'data-core-filepond') >= 16, 'Portada y galería montan CoreFilePond con límites y tipos admitidos por Blog.');
$assert(str_contains($rendered, 'name="cover_file"') && str_contains($rendered, 'name="gallery_json"') && str_contains($rendered, 'name="content_html"'), 'La portada y los campos hidden mantienen los nombres del payload de guardado.');
$assert(str_contains($rendered, 'enctype="multipart/form-data"') && str_contains($view, 'new FormData(this.formEl())'), 'El submit JSON conserva la carga de archivo StoreAsFile dentro de FormData(form).');
$assert(str_contains($rendered, 'data-core-select="1"') && str_contains($rendered, 'name="category_id"'), 'La categoría conserva su payload nativo bajo CoreSelect.');
$assert(str_contains($rendered, 'data-core-form-choice="1"') && str_contains($rendered, 'name="tag_ids[]" value="7"'), 'Los tags conservan el array tag_ids[] bajo CoreChoice.');
$assert(str_contains($rendered, '@core:filepond:addfile.window="handleGalleryFilePond($event)"') && str_contains($rendered, 'window.CoreFilePond.mount(form)'), 'El listener CoreFilePond queda en el root Alpine y el montaje es idempotente por input.');
$assert(str_contains($view, "this.apiUrl('blog_upload_image')") && str_contains($view, "fd.append('file', f)"), 'La galería conserva el endpoint Blog y el campo multipart file.');
$assert(str_contains($rendered, 'name="save_mode"') && str_contains($view, "save('publish')") && str_contains($view, "save('schedule')"), 'Los modos publicar/programar mantienen los contratos actuales.');
$assert(str_contains($rendered, 'class="' . s(ui_field_classes('text')) . '"') && str_contains($rendered, 'class="' . s(ui_field_classes('textarea')) . '"'), 'Los campos de texto y áreas usan la geometría CoreForm.');
$assert(str_contains($rendered, 'class="' . s(ui_field_label_classes()) . '"') && str_contains($rendered, 'for="nxbg-title"'), 'Las etiquetas de CoreForm se asocian por id.');
$assert(str_contains($rendered, 'data-core-action="primary"') && str_contains($rendered, 'data-core-action="ghost"'), 'Las acciones estáticas delegan en CoreAction.');

$pdo->exec("INSERT INTO blog_posts (id, blog_id, title, slug, status, cover_image, gallery_json, content_html) VALUES (9, 1, 'Post existente', 'post-existente', 'published', 'cover.jpg', '[\"gallery.jpg\"]', '<p>HTML existente</p>')");
$pdo->exec('INSERT INTO blog_post_tags (post_id, tag_id) VALUES (9, 7)');
$_GET['id'] = '9';
ob_start();
include __DIR__ . '/../views/post_form.php';
$renderedEdit = (string) ob_get_clean();
$assert(str_contains($renderedEdit, 'name="status" data-core-select="1"') && str_contains($renderedEdit, 'value="published" selected'), 'La edición conserva el estado actual mediante CoreSelect nativo.');
$assert(str_contains($renderedEdit, 'name="tag_ids[]" value="7" checked'), 'La selección previa de tags conserva checked y tag_ids[].');
$assert(str_contains($renderedEdit, 'id="nxbg-gallery-json"') && str_contains($renderedEdit, 'gallery.jpg'), 'La galería existente se repuebla sin cambiar el JSON hidden.');

if ($failures !== []) {
    fwrite(STDERR, implode("\n", $failures) . "\n");
    exit(1);
}

echo "OK: Editor Blog conserva payloads y conecta CoreFilePond/CoreChoice/CoreSelect.\n";
