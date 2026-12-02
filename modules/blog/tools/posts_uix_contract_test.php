<?php
declare(strict_types=1);

$root = dirname(__DIR__, 3);
$view = (string) file_get_contents(__DIR__ . '/../views/posts.php');
$export = (string) file_get_contents(__DIR__ . '/../actions/blog_export.php');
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
$pdo->exec("INSERT INTO blog_blogs (id, name, status, embed_token) VALUES (1, 'Blog contratos', 'active', 'posts-contract-token')");
$pdo->exec("INSERT INTO blog_categories (id, blog_id, name, color) VALUES (3, 1, 'Guías', '#2563eb')");
$pdo->exec("INSERT INTO blog_tags (id, blog_id, name) VALUES (7, 1, 'Mascotas')");
$pdo->exec("INSERT INTO blog_posts (id, blog_id, category_id, title, slug, status, publish_at, likes_count, views_count) VALUES (9, 1, 3, 'Post contrato', 'post-contrato', 'scheduled', '2099-09-24 10:00:00', 2, 11)");
$pdo->exec('INSERT INTO blog_post_tags (post_id, tag_id) VALUES (9, 7)');

$_GET = ['blog_id' => '1', 'q' => 'contrato', 'st' => 'scheduled', 'cat' => '3', 'tag' => '7', 'fd' => '2099-09-01', 'fh' => '2099-09-30'];
$module_action_result = null;
ob_start();
include __DIR__ . '/../views/posts.php';
$rendered = (string) ob_get_clean();

$assert(substr_count($rendered, 'data-core-select-engine="native"') === 7, 'Los filtros y opciones de exportación declaran CoreSelect nativo para sus listas cortas.');
$assert(substr_count($rendered, 'data-core-form-choice="1"') === 3, 'Los formatos CSV/XLS/PDF usan CoreChoice.');
$assert(substr_count($rendered, 'data-core-action=') >= 9, 'Las acciones de cabecera, filas, estado, exportación y filtros usan CoreAction.');
$assert(str_contains($rendered, 'name="q" aria-label="Buscar posts por título, extracto o hashtag" value="contrato"'), 'La búsqueda conserva su nombre y valor GET.');
$assert(str_contains($rendered, 'name="st"') && str_contains($rendered, 'value="scheduled" selected'), 'El filtro de estado conserva el contrato y la selección actual.');
$assert(str_contains($rendered, 'name="cat"') && str_contains($rendered, 'value="3" selected') && str_contains($rendered, 'name="tag"'), 'Categoría y tag mantienen los nombres GET y sus selecciones.');
$assert(str_contains($rendered, 'name="fd" value="2099-09-01"') && str_contains($rendered, 'name="fh" value="2099-09-30"'), 'Las fechas de filtro se repueblan bajo sus nombres GET.');
$assert(str_contains($rendered, 'hx-target="#nxbg-region"') && str_contains($rendered, 'hx-swap="outerHTML"') && str_contains($rendered, 'name="partial" value="table"'), 'Filtros, orden y refresco mantienen la región HTMX parcial.');
$assert(str_contains($rendered, 'action="router.php?view=blog_posts&amp;action=blog_export&amp;blog_id=1&amp;q=contrato&amp;estado=scheduled&amp;categoria=3&amp;tag=7"'), 'La exportación envía la ruta y los filtros con los nombres que consume blog_export.');
$assert(str_contains($rendered, 'name="periodo"') && str_contains($rendered, 'name="month" x-bind:disabled="modo !== \'mes\'"') && substr_count($rendered, 'name="year"') === 2 && str_contains($rendered, 'x-bind:disabled="modo !== \'anio\'"'), 'Los selectores mes/año usan los parámetros reales del action y solo envían el periodo activo.');
$assert(str_contains($rendered, "modo === 'rango' ? 'from' : 'range_from'") && str_contains($rendered, "modo === 'rango' ? 'to' : 'range_to'"), 'El rango elegido emite from/to sin competir con las fechas del filtro actual.');
$assert(str_contains($rendered, 'name="from" value="2099-09-01" x-bind:disabled="modo !== \'filtros\'"') && str_contains($rendered, 'name="to" value="2099-09-30"'), 'El modo filtros exporta el rango aplicado a la lista.');
$assert(str_contains($rendered, 'name="formato" value="pdf" checked') && str_contains($rendered, 'type="submit"'), 'La exportación mantiene PDF inicial y un envío POST efectivo.');
$assert(str_contains($rendered, 'aria-current="page"') && str_contains($rendered, 'ui-selectable--tab'), 'La navegación conserva las pestañas como CoreSelectable y anuncia la vista actual.');
$assert(!str_contains($rendered, 'name="modo"') && !str_contains($rendered, 'name="rango_desde"') && !str_contains($rendered, 'name="rango_hasta"'), 'No quedan nombres incompatibles con blog_export.');
$assert(str_contains($export, "\$_REQUEST['periodo']") && str_contains($export, "\$_REQUEST['month']") && str_contains($export, "\$_REQUEST['year']") && str_contains($export, "\$_REQUEST['from']") && str_contains($export, "\$_REQUEST['estado']") && str_contains($export, "\$_REQUEST['categoria']"), 'El payload probado coincide con los parámetros leídos por el action real.');
$assert(str_contains($view, "include dirname(__DIR__, 3) . '/views/partials/core_action.php'") && str_contains($view, "include dirname(__DIR__, 3) . '/views/partials/core_form_choice.php'"), 'La vista emite acciones y elecciones desde los partials declarativos del core.');

$_GET['partial'] = 'table';
ob_start();
include __DIR__ . '/../views/posts.php';
$partial = (string) ob_get_clean();
$assert(str_contains($partial, 'id="nxbg-region"') && str_contains($partial, 'Post contrato'), 'La respuesta parcial sigue devolviendo la región y las filas del listado.');
$assert(!str_contains($partial, 'id="nxbg-posts-root"') && !str_contains($partial, 'id="nxbg-filters"'), 'El endpoint partial no duplica shell, filtros ni controles globales.');

if ($failures !== []) {
    fwrite(STDERR, implode("\n", $failures) . "\n");
    exit(1);
}

echo "OK: Posts Blog conserva GET/HTMX y exporta con los parámetros del action usando CoreForm/CoreSelect/CoreChoice/CoreAction.\n";
