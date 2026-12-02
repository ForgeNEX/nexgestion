<?php
declare(strict_types=1);

$view = (string) file_get_contents(__DIR__ . '/../views/panel.php');
$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) $failures[] = $message;
};

require_once dirname(__DIR__, 3) . '/helpers.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/ui.php';

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$GLOBALS['pdo'] = $pdo;
$assert(bg_ensure_schema($pdo), 'El esquema SQLite de Blog se prepara para el render contractual.');
$pdo->exec("INSERT INTO blog_blogs (id, name, site_url, description, status, embed_token) VALUES (1, 'Blog panel', 'https://example.test', 'Descripción', 'active', 'panel-contract-token')");
$pdo->exec("INSERT INTO blog_posts (blog_id, title, slug, status) VALUES (1, 'Post', 'post', 'published')");
$_GET = ['q' => 'panel', 'fs' => 'active', 'fd' => '2026-01-01', 'fh' => '2026-12-31'];
$module_action_result = null;
ob_start();
include __DIR__ . '/../views/panel.php';
$rendered = (string) ob_get_clean();

$assert(str_contains($rendered, 'name="q" value="panel"') && str_contains($rendered, 'name="fs"') && str_contains($rendered, 'name="fd"') && str_contains($rendered, 'name="fh"'), 'Los filtros GET y sus valores se conservan.');
$assert(str_contains($rendered, 'hx-target="#nxbg-region"') && str_contains($rendered, 'hx-swap="outerHTML"'), 'Búsqueda, filtros y paginación mantienen el target HTMX de la región.');
$assert(substr_count($rendered, 'data-core-select="1"') === 6, 'Los enums de filtro, edición y exportación declaran CoreSelect nativo.');
$assert(str_contains($rendered, 'class="' . s(ui_field_classes('text')) . '"') && str_contains($rendered, 'class="' . s(ui_field_classes('textarea')) . '"'), 'Los campos de búsqueda, blog, exportación y código usan geometría CoreForm.');
$assert(str_contains($rendered, 'for="nxbg-f-name"') && str_contains($rendered, 'id="nxbg-f-name"') && str_contains($rendered, 'name="name"'), 'Los labels del modal quedan asociados sin cambiar el payload.');
$assert(substr_count($rendered, 'data-core-form-choice="1"') === 3 && str_contains($rendered, 'name="formato" value="pdf" checked'), 'Los formatos conservan el grupo radio y su selección inicial en CoreChoice.');
$assert(str_contains($rendered, 'name="periodo"') && str_contains($rendered, 'name="blog_id"') && str_contains($rendered, 'name="year_m"') && str_contains($rendered, 'name="month"') && str_contains($rendered, 'name="year"') && str_contains($rendered, 'name="from"') && str_contains($rendered, 'name="to"'), 'El payload de exportación conserva nombres y valores de sus períodos.');
$assert(str_contains($rendered, 'data-core-action="primary"') && str_contains($rendered, 'data-bg-create') && str_contains($rendered, 'data-bg-copy="snippet"'), 'CoreAction conserva los hooks usados por create/copy y las acciones de fila.');
$assert(str_contains($rendered, 'data-bg-edit') && str_contains($rendered, 'data-bg-code') && str_contains($rendered, 'data-bg-duplicate') && str_contains($rendered, 'data-bg-delete'), 'Los hooks delegados de las acciones por fila se preservan.');
$assert(str_contains($view, "document.addEventListener('click'") && str_contains($view, "window.__bgExport('filtros')") && str_contains($view, "nxbgApi('blog_delete')"), 'Se mantiene el ciclo JS delegado del panel y las acciones API.');
$assert(str_contains($rendered, 'onclick="event.stopPropagation()"') && str_contains($rendered, 'hx-get="router.php?view=blog_posts&amp;blog_id=1"'), 'Las acciones por fila conservan stopPropagation y navegación HTMX.');

$_GET['partial'] = 'table';
ob_start();
include __DIR__ . '/../views/panel.php';
$renderedPartial = (string) ob_get_clean();
$assert(str_contains($renderedPartial, 'id="nxbg-region"') && str_contains($renderedPartial, 'data-core-action="ghost"'), 'La respuesta parcial sigue incluyendo solo la región y sus acciones contractuales.');
$assert(!str_contains($renderedPartial, 'id="nxbg-modal-edit"'), 'El endpoint partial no duplica ni devuelve los modales del panel.');

if ($failures !== []) {
    fwrite(STDERR, implode("\n", $failures) . "\n");
    exit(1);
}

echo "OK: Panel Blog conserva filtros/HTMX, edición y exportación bajo las primitivas del core.\n";
