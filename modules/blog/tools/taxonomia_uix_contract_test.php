<?php
declare(strict_types=1);

$root = dirname(__DIR__, 3);
$view = (string) file_get_contents(__DIR__ . '/../views/taxonomia.php');
$manifest = json_decode((string) file_get_contents(__DIR__ . '/../manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) $failures[] = $message;
};

require_once $root . '/helpers.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/ui.php';

final class BlogTaxonomyPermissionFixture
{
    public function __construct(private array $allowed) {}

    public function tienePermiso(string $module, string $permission, ?int $groupId = null): bool
    {
        return $module === 'blog' && $groupId === 5 && in_array($permission, $this->allowed, true);
    }
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$GLOBALS['pdo'] = $pdo;
$assert(bg_ensure_schema($pdo), 'El esquema SQLite de Blog se prepara para el render contractual.');
$pdo->exec("INSERT INTO blog_blogs (id, name, status, embed_token) VALUES (1, 'Blog taxonomía', 'active', 'taxonomy-contract-token')");
$pdo->exec("INSERT INTO blog_categories (id, blog_id, name, description, color) VALUES (3, 1, 'Guías', 'Ayuda y tutoriales', '#2563eb')");
$pdo->prepare('INSERT INTO blog_tags (id, blog_id, name) VALUES (7, 1, ?)')->execute(["O'Hara"]);
$pdo->exec("INSERT INTO blog_posts (id, blog_id, category_id, title, slug, status) VALUES (9, 1, 3, 'Post taxonomía', 'post-taxonomia', 'draft')");
$pdo->exec('INSERT INTO blog_post_tags (post_id, tag_id) VALUES (9, 7)');

$current_group_id = 5;
$gestor_modulos = new BlogTaxonomyPermissionFixture(['blog_taxonomia.crear', 'blog_taxonomia.eliminar']);
$module_action_result = null;
$_GET = ['blog_id' => '1'];
ob_start();
include __DIR__ . '/../views/taxonomia.php';
$rendered = (string) ob_get_clean();

$assert(substr_count($rendered, 'class="' . s(ui_field_classes('text', 'sm'))) === 6, 'Los buscadores y campos en línea usan CoreForm con la densidad compacta.');
$assert(substr_count($rendered, 'class="' . s(ui_field_classes('color', 'sm', 'auto')) . '"') === 2, 'Los dos selectores de color conservan el valor de negocio bajo CoreForm color.');
$assert(str_contains($rendered, 'for="nxbg-tax-category-name-new"') && str_contains($rendered, 'id="nxbg-tax-category-name-new"') && str_contains($rendered, 'name="name" required'), 'El alta de categoría conserva el name y asocia su label.');
$assert(str_contains($rendered, 'name="description"') && str_contains($rendered, 'name="color"') && str_contains($rendered, 'name="id" value="3"'), 'La edición conserva id, description y color del contrato POST.');
$assert(str_contains($rendered, 'data-core-action="primary"') && str_contains($rendered, 'data-core-action="danger"'), 'Guardar/crear y eliminar usan las variantes CoreAction correspondientes.');
$assert(str_contains($rendered, 'data-id="3"') === false && str_contains($rendered, 'bgCatDelete(3,') && str_contains($rendered, 'bgTagDelete(7,'), 'Las acciones delegadas conservan ids/contadores y escapan nombres arbitrarios.');
$assert(str_contains($rendered, 'hx-get="router.php?view=blog_taxonomia&amp;blog_id=1"') && str_contains($rendered, 'hx-target="#main-content"') && str_contains($rendered, 'hx-swap="innerHTML"'), 'Tabs y navegación mantienen los destinos HTMX.');
$assert(str_contains($rendered, 'ui-selectable--tab') && str_contains($rendered, 'aria-current="page"'), 'La sección activa se expresa mediante CoreSelectable y aria-current.');
$assert(str_contains($view, "post('blog_category_save'") && str_contains($view, "post('blog_category_delete'") && str_contains($view, "post('blog_tag_save'") && str_contains($view, "post('blog_tag_delete'"), 'Las acciones conservan sus identificadores API y POST.');

$writeAction = null;
$deleteAction = null;
foreach ($manifest['actions'] as $action) {
    if (($action['id'] ?? '') === 'blog_category_save') $writeAction = $action;
    if (($action['id'] ?? '') === 'blog_category_delete') $deleteAction = $action;
}
$assert(($writeAction['permission'] ?? '') === 'blog_taxonomia.crear' && str_contains((string) file_get_contents(__DIR__ . '/../actions/blog_category_save.php'), "['blog_taxonomia.crear', 'blog_taxonomia.editar']"), 'El manifest declara crear, pero la action también permite editar mediante el guard de staff.');
$assert(($deleteAction['permission'] ?? '') === 'blog_taxonomia.eliminar', 'El borrado visible exige el permiso declarado por el manifest/action.');

$gestor_modulos = new BlogTaxonomyPermissionFixture(['blog_taxonomia.eliminar']);
ob_start();
include __DIR__ . '/../views/taxonomia.php';
$deleteOnly = (string) ob_get_clean();
$assert(!str_contains($deleteOnly, 'nxbg-tax-category-name-new') && !str_contains($deleteOnly, 'Editar categoría'), 'Un grupo sin permiso efectivo de escritura no ve altas ni edición.');
$assert(str_contains($deleteOnly, 'Eliminar categoría') && str_contains($deleteOnly, 'Eliminar tag'), 'Un grupo con permiso de eliminación puede borrar sin recibir controles de escritura.');

$gestor_modulos = new BlogTaxonomyPermissionFixture(['blog_taxonomia.editar']);
ob_start();
include __DIR__ . '/../views/taxonomia.php';
$editOnly = (string) ob_get_clean();
$assert(str_contains($editOnly, 'nxbg-tax-category-name-new') && str_contains($editOnly, 'Guardar categoría'), 'El permiso editar aceptado por la action mantiene visibles las mutaciones de escritura.');

$gestor_modulos = new BlogTaxonomyPermissionFixture([]);
ob_start();
include __DIR__ . '/../views/taxonomia.php';
$viewOnly = (string) ob_get_clean();
$assert(str_contains($viewOnly, 'Guías') && str_contains($viewOnly, 'O&#039;Hara'), 'La vista read-only conserva los datos de categorías y tags.');
$viewOnlyMarkup = (string) preg_replace('/<!--.*?-->/s', '', $viewOnly);
$assert(!str_contains($viewOnlyMarkup, 'Eliminar categoría') && !str_contains($viewOnlyMarkup, 'Crear categoría'), 'La vista read-only oculta todas las mutaciones.');

if ($failures !== []) {
    fwrite(STDERR, implode("\n", $failures) . "\n");
    exit(1);
}

echo "OK: Taxonomía Blog conserva render, names/API/HTMX y visibilidad por permiso usando CoreForm/CoreAction/CoreSelectable.\n";
