<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$source = (string) file_get_contents($root . '/views/tareas.php');
$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$assert(preg_match("/new ListDefinition\(\s*'tareas'/", $source) === 1, 'Tareas declara una definición CoreList completa.');
$assert(str_contains($source, "contractVersion: 'v2'") && str_contains($source, 'new ListState(') && str_contains($source, 'new ListResult('), 'Tareas declara el estado y resultado v2.');
$assert(str_contains($source, "include __DIR__ . '/partials/core_list_complete.php';"), 'Tareas delega el chrome al compositor canónico.');
$assert(str_contains($source, "ListSearch::server('search'") && str_contains($source, "new ListFilter('status'") && str_contains($source, "new ListFilter('label_id'"), 'Tareas declara búsqueda persistente y filtros secundarios.');
$assert(str_contains($source, "new ListPagination::cursor") === false && str_contains($source, 'ListPagination::cursor([50, 100, 200], 100)'), 'Tareas conserva su paginación por cursor declarada.');
$assert(str_contains($source, "new ListSort(\$taskSortOptions, 'id_desc')") && str_contains($source, '$listOrderBy = match ($taskSort)'), 'Tareas aplica el orden declarado en servidor.');
$assert(str_contains($source, 'data-task-labels-open="1"') && str_contains($source, 'data-core-hover-card="1"'), 'Tareas conserva la utilidad de etiquetas y Hover Cards autorizadas.');
$assert(!str_contains($source, 'tasks-grid-sort') && !str_contains($source, 'applyGridSort'), 'Tareas elimina el orden local previo al compositor.');
$assert(substr_count($source, 'hx-sync="#main-content:queue all"') >= 2, 'Los borrados de lista y Kanban se serializan antes de sustituir el contenido principal.');
$assert(str_contains($source, 'window.crmRequestMainContentRefresh({') && str_contains($source, 'routerUrl: reloadUrl') && str_contains($source, 'adminFallbackUrl: pushUrl'), 'Los refrescos locales de Tareas se agrupan mediante la primitive del shell.');

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
