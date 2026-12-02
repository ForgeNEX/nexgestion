<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$source = (string) file_get_contents($root . '/views/notas.php');
$rowsPartial = (string) file_get_contents($root . '/views/partials/notas/core_list_rows.php');
$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$assert(preg_match("/new ListDefinition\(\s*'notas'/", $source) === 1, 'Notas declara una definición CoreList completa.');
$assert(str_contains($source, "contractVersion: 'v2'") && str_contains($source, 'new ListState(') && str_contains($source, 'new ListResult('), 'Notas declara estado y resultado v2.');
$assert(str_contains($source, "include __DIR__ . '/partials/core_list_complete.php';"), 'Notas delega la lista al compositor canónico.');
$assert(str_contains($source, "include __DIR__ . '/partials/notas/core_list_rows.php';"), 'Notas entrega sus filas ricas al compositor sin duplicar el chrome.');
$assert(str_contains($rowsPartial, 'data-core-list-row=') && str_contains($rowsPartial, 'data-core-list-column="acciones"'), 'Las filas de Notas cumplen el contrato de celdas CoreList.');
$assert(str_contains($rowsPartial, 'data-note-title-preview="1"') && str_contains($rowsPartial, 'data-core-hover-card="1"') && str_contains($rowsPartial, 'md:group-hover:opacity-100'), 'Notas conserva vista previa, Hover Card y acciones por hover del dominio.');
$assert(str_contains($source, "ListSearch::server('search'") && str_contains($source, "new ListFilter('category'") && str_contains($source, "new ListFilter('tag'"), 'Notas declara búsqueda persistente y filtros secundarios.');
$assert(!str_contains($source, 'LIKE :search'), 'Notas no reutiliza un marcador PDO de búsqueda en expresiones LIKE múltiples.');
$assert(str_contains($source, ':core_search_title') && str_contains($source, ':core_search_content') && str_contains($source, ':task_search_title') && str_contains($source, ':client_note_search_content') && str_contains($source, ':prospect_note_search_content'), 'Notas declara marcadores PDO únicos para título y contenido de cada origen.');
$assert(str_contains($source, 'ListPagination::cursor([10, 25, 50, 100], 25)') && str_contains($source, "new ListSort(\$notesSortOptions, 'created_desc')"), 'Notas declara cursor y orden servidor.');
$assert(str_contains($source, "\$_GET['origin'] ?? 'notas'") && str_contains($source, "['', 'notas', 'tareas', 'clientes', 'prospectos', 'externo']"), 'Notas normaliza el filtro de origen que declara.');
$assert(str_contains($source, '// core-list-v1-chrome: non-list-modes') && str_contains($source, "if (\$mode !== 'lista')"), 'Notas acota el chrome v1 a Cuadrícula.');
$assert(str_contains($source, 'data-notes-view-mode="lista"') && str_contains($source, 'data-notes-view-mode="cuadricula"'), 'Notas conserva sus modos en el hero.');
$assert(!str_contains($source, 'bulk_assign_category') || str_contains($source, "if (\$mode !== 'lista')"), 'La selección masiva heredada no se activa en la lista v2 sin contrato autorizado.');

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
