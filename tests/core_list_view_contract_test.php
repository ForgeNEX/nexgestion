<?php
declare(strict_types=1);

$baseDir = realpath(__DIR__ . '/..') ?: dirname(__DIR__);
$failures = 0;

$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$views = [
    'views/prospectos.php' => ['root' => 'prospectos', 'columns' => 5, 'sortable_columns' => 2],
    'views/partials/clientes/lista.php' => ['root' => 'clientes', 'columns' => 6, 'sortable_columns' => 2],
];

foreach ($views as $relativePath => $expected) {
    $code = (string) file_get_contents($baseDir . DIRECTORY_SEPARATOR . $relativePath);
    $usesFilterPopover = str_contains($code, "core_table_filters_popover.php");
    $filterPopoverCode = $usesFilterPopover
        ? (string) file_get_contents($baseDir . DIRECTORY_SEPARATOR . 'views/partials/core_table_filters_popover.php')
        : '';
    $root = 'data-core-list="' . $expected['root'] . '"';
    $surfaceRoot = "'data-core-list' => '" . $expected['root'] . "'";
    $assert(str_contains($code, $root) || str_contains($code, $surfaceRoot), "{$relativePath}: declara raiz {$expected['root']}");
    $assert(
        str_contains($code, 'data-core-list-toggle="filters"') || ($usesFilterPopover && str_contains($filterPopoverCode, 'data-core-list-toggle')),
        "{$relativePath}: declara toggle de filtros"
    );
    $assert(str_contains($code, 'data-core-list-toggle="columns"'), "{$relativePath}: declara toggle de columnas");
    $assert(
        str_contains($code, "'data-core-list-panel' => 'filters'") || ($usesFilterPopover && str_contains($filterPopoverCode, 'data-core-list-panel')),
        "{$relativePath}: declara panel de filtros"
    );
    $assert(str_contains($code, "'data-core-list-panel' => 'columns'"), "{$relativePath}: declara panel de columnas");
    $assert(substr_count($code, 'data-core-list-column-toggle=') >= $expected['columns'], "{$relativePath}: declara toggles de columnas");
    $columnMarkers = substr_count($code, 'data-core-list-column=') + substr_count($code, 'data-grid-col=');
    $assert($columnMarkers >= $expected['columns'] * 2, "{$relativePath}: marca encabezados y celdas de columnas");
    $assert(str_contains($code, 'data-core-list-sort-mode="client"') && substr_count($code, 'data-core-list-sort-trigger') >= $expected['sortable_columns'], "{$relativePath}: reutiliza el trigger CoreList para sus órdenes locales autorizados.");
}

$completeViews = [
    'views/tareas.php' => [
        'root' => 'tareas',
        'columns' => 9,
        'sortable_columns' => 3,
        'legacy' => [],
    ],
    'views/notas.php' => [
        'root' => 'notas',
        'columns' => 5,
        'sortable_columns' => 4,
        'legacy' => [],
        'constructor_columns' => true,
    ],
    'views/whiteboards.php' => [
        'root' => 'whiteboards',
        'columns' => 7,
        'sortable_columns' => 2,
        'legacy' => ['core_table_toolbar.php', 'core_table_footer.php', 'whiteboards-grid-filter', 'whiteboards-filter-search', 'whiteboards-grid-sort', 'renderWhiteboardGrid', 'data-wb-col-toggle'],
        'constructor_columns' => true,
    ],
    'views/formularios/manage.php' => [
        'root' => 'formularios-manage',
        'columns' => 7,
        'sortable_columns' => 4,
        'legacy' => ['core_table_toolbar.php', 'core_table_footer.php', 'forms-filters-form', 'forms-grid-body', 'forms-grid-sort'],
        'constructor_columns' => true,
    ],
    'views/formularios/submissions.php' => [
        'root' => 'formularios-submissions',
        'columns' => 9,
        'sortable_columns' => 4,
        'legacy' => ['core_table_toolbar.php', 'core_table_footer.php', 'submissions-grid-filter', 'submissions-filter-search', 'submissions-grid-sort'],
        'constructor_columns' => true,
    ],
    'views/partials/knowledge/_books_table.php' => [
        'root' => 'knowledge',
        'columns' => 8,
        'sortable_columns' => 3,
        'legacy' => ['core_table_toolbar.php', 'core_table_footer.php', 'knowledge-grid-sort', 'knowledge-filters-form'],
        'constructor_columns' => true,
    ],
    'views/booking_panel.php' => [
        'root' => 'agenda',
        'columns' => 6,
        'sortable_columns' => 4,
        'legacy' => ['core_table_filters_panel.php', 'booking-grid-sort'],
    ],
    'views/tickets.php' => [
        'root' => 'tickets',
        'columns' => 8,
        'sortable_columns' => 3,
        'legacy' => ['core_table_toolbar.php', 'core_table_footer.php', 'ticketsSearchTimer', 'applyGridSort', 'tickets-page-btn'],
    ],
    'views/extracciones.php' => [
        'root' => 'extraction-records',
        'columns' => 11,
        'sortable_columns' => 0,
        'legacy' => ['core_table_toolbar.php', 'core_table_footer.php', 'extractions-grid-filter', 'extractions-grid-sort', 'data-ex-col-toggle'],
    ],
    'views/usuarios.php' => [
        'root' => 'usuarios',
        'columns' => 5,
        'sortable_columns' => 3,
        'legacy' => ['core_table_toolbar.php', 'core_table_footer.php', 'users-list-search-form', 'users-grid-sort', 'users-per-page'],
    ],
    'views/propuestas_presupuestos.php' => [
        'root' => 'propuestas-presupuestos',
        'columns' => 10,
        'sortable_columns' => 3,
        'legacy' => ['core_table_toolbar.php', 'core_table_footer.php', 'pp-grid-filter', 'pp-grid-columns', 'pp-budgets-table', 'bindSortControl'],
        'constructor_columns' => true,
    ],
    'views/partials/gestion_facturacion.php' => [
        'root' => 'facturacion',
        'columns' => 7,
        'sortable_columns' => 3,
        'legacy' => ['core_table_toolbar.php', 'core_table_footer.php', 'billing-grid-filter', 'id="billing-q"', 'billing-documents-table', 'gestion-facturacion-list-v1'],
        'constructor_columns' => true,
    ],
    'views/partials/gestion_gastos.php' => [
        'root' => 'gastos',
        'columns' => 7,
        'sortable_columns' => 3,
        'legacy' => ['core_table_toolbar.php', 'core_table_footer.php', 'data-expense-search', 'data-expense-category-filter', 'data-expense-relation-filter', 'filterRows'],
        'constructor_columns' => true,
    ],
];
foreach ($completeViews as $relativePath => $expected) {
    $code = (string) file_get_contents($baseDir . DIRECTORY_SEPARATOR . $relativePath);
    $assert(preg_match("/new ListDefinition\\(\\s*'" . preg_quote($expected['root'], '/') . "'/", $code) === 1, "{$relativePath}: declara definición {$expected['root']}");
    $assert(str_contains($code, "contractVersion: 'v2'"), "{$relativePath}: declara contrato v2");
    $assert(str_contains($code, 'new ListState('), "{$relativePath}: normaliza el estado CoreList");
    $assert(str_contains($code, 'new ListResult('), "{$relativePath}: entrega resultado autorizado");
    $assert(str_contains($code, 'core_list_complete.php'), "{$relativePath}: delega el chrome al compositor completo");
    $columnDeclarations = !empty($expected['constructor_columns'])
        ? substr_count($code, 'new ListColumn(')
        : substr_count($code, 'data-core-list-column=');
    $assert($columnDeclarations >= $expected['columns'], "{$relativePath}: sus filas declaran las columnas del contrato");
    $assert(substr_count($code, 'sortValues:') >= $expected['sortable_columns'], "{$relativePath}: declara solamente cabeceras con órdenes ya autorizados.");
    foreach ($expected['legacy'] as $legacyNeedle) {
        $assert(!str_contains($code, $legacyNeedle), "{$relativePath}: elimina chrome o estado local {$legacyNeedle}");
    }
}

$runtime = (string) file_get_contents($baseDir . DIRECTORY_SEPARATOR . 'assets/js/core-list.js');
$assert(str_contains($runtime, "document.body.addEventListener('htmx:afterSwap'"), 'CoreList se remonta tras HTMX');
$assert(str_contains($runtime, 'data-core-list-toggle'), 'CoreList delega toggles de panel');
$assert(str_contains($runtime, 'data-core-list-column-toggle'), 'CoreList delega toggles de columna');
$assert(str_contains($runtime, 'restorePanels(root)'), 'CoreList restaura paneles persistentes');
$adminShell = (string) file_get_contents($baseDir . DIRECTORY_SEPARATOR . 'admin.php');
$assert(
    str_contains($adminShell, '$core_list_js_version')
        && str_contains($adminShell, '$asset_url($core_list_js_rel_path . \'?v=\''),
    'El shell invalida la caché de CoreList cuando cambia su runtime.'
);

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
