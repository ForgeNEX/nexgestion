<?php
declare(strict_types=1);

$baseDir = realpath(__DIR__ . '/..') ?: dirname(__DIR__);
$source = (string) file_get_contents($baseDir . '/views/partials/knowledge/_books_table.php');
$rows = (string) file_get_contents($baseDir . '/views/partials/knowledge/_books_table_rows.php');
$knowledgeView = (string) file_get_contents($baseDir . '/views/knowledge.php');
$statusAction = (string) file_get_contents($baseDir . '/actions/knowledge/update_book_status.php');
$router = (string) file_get_contents($baseDir . '/router.php');
$failures = 0;

$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$assert(str_contains($source, "contractVersion: 'v2'"), 'Knowledge declara CoreList v2.');
$assert(str_contains($source, 'use App\\UI\\List\\ListDefinition;'), 'El partial importa sus tipos CoreList en su propio ámbito PHP.');
$assert(str_contains($source, "include __DIR__ . '/../core_list_complete.php';"), 'Knowledge delega el chrome al compositor canónico.');
$assert(str_contains($source, "ListSearch::server('search'"), 'Knowledge declara búsqueda de servidor persistente.');
$assert(!str_contains($source, 'core_table_toolbar.php') && !str_contains($source, 'knowledge-filters-form'), 'Knowledge elimina el chrome y el formulario local.');
$assert(str_contains($rows, 'data-core-list-row=') && substr_count($rows, 'data-core-list-column=') === 8, 'Las filas de Knowledge cumplen el contrato de tabla v2.');
$assert(str_contains($rows, '$knowledgeHtmxAttrs($rowReadParams)'), 'Las filas conservan la navegación HTMX del dominio.');
$assert(str_contains($knowledgeView, 'update_book_status') && str_contains($rows, 'data-core-select'), 'Knowledge ofrece cambio rápido de estado mediante la acción acotada y un CoreSelect.');
$assert(str_contains($source, "'Artículos'"), 'Knowledge nombra la jerarquía editorial en español.');
$assert(
    str_contains($router, "'update_book_status' => 'knowledge.editar'")
        && str_contains($statusAction, 'SET status = :status')
        && !str_contains($statusAction, 'SET slug ='),
    'La acción de estado requiere edición y no sobrescribe los campos editoriales del libro.'
);

require_once $baseDir . '/vendor/autoload.php';
// El partial compone botones con la primitiva de `helpers.php`.
require_once $baseDir . '/helpers.php';
require_once $baseDir . '/actions/knowledge/_knowledge_utils.php';
if (!function_exists('s')) {
    function s(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}
if (!function_exists('ui_badge_classes')) {
    function ui_badge_classes(string $color, string $variant, string $size): string
    {
        return 'badge';
    }
}

$books = [['id' => 7, 'title' => 'Operativa']];
$articles = [['id' => 9, 'book_title' => 'Operativa', 'title' => 'Inicio']];
$knowledgeBookRows = [[
    'id' => 7,
    'title' => 'Operativa',
    'description' => 'Guía interna',
    'owner_name_resolved' => 'Equipo',
    'visibility' => 'internal',
    'article_count_visible' => 1,
    'page_count_visible' => 1,
    'status' => 'published',
    'updated_sort' => '2026-08-12 16:00:00',
    'first_article_id' => 9,
    'first_page_id' => 11,
]];
$knowledgeBookTotal = 1;
$search = '';
$bookFilter = 0;
$articleFilter = 0;
$statusFilter = '';
$visibilityFilter = '';
$sortMode = 'updated_desc';
$knowledgePage = 1;
$knowledgePerPage = 10;
$statusChipMap = ['published' => 'badge'];
$visibilityChipMap = ['internal' => 'badge'];
$knowledgeCanEditContent = false;
$knowledgeBookStatusActionUrl = 'router.php?view=knowledge&action=update_book_status';
$knowledgeListAdminUrl = 'admin.php?view=knowledge&modo=lista';
$knowledgeAdminUrl = static fn(array $params = []): string => 'admin.php?' . http_build_query(array_merge(['view' => 'knowledge'], $params));
$knowledgeHtmxAttrs = static fn(array $params = []): string => 'hx-get="router.php?' . s(http_build_query(array_merge(['view' => 'knowledge'], $params))) . '" hx-target="#main-content"';

try {
    ob_start();
    include $baseDir . '/views/partials/knowledge/_books_table.php';
    $rendered = (string) ob_get_clean();
    $assert(str_contains($rendered, 'data-core-list="knowledge"') && str_contains($rendered, 'Operativa'), 'Knowledge compone la tabla v2 sin error de clases ni de partial.');
} catch (Throwable $error) {
    if (ob_get_level() > 0) {
        ob_end_clean();
    }
    $assert(false, 'Knowledge compone la tabla v2 sin error de clases ni de partial: ' . $error->getMessage());
}

$assert(knowledge_status_label('published') === 'Publicado', 'El vocabulario de estados de Knowledge se presenta en español.');
$assert(knowledge_visibility_label('internal') === 'Solo interno', 'El vocabulario de visibilidad de Knowledge se presenta en español.');

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
