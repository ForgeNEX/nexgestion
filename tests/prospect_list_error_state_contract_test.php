<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$view = (string) file_get_contents($root . '/views/prospectos.php');
$coreStatePartial = (string) file_get_contents($root . '/views/partials/core_state.php');

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$between = static function (string $source, string $start, string $end): string {
    $startOffset = strpos($source, $start);
    if ($startOffset === false) {
        return '';
    }
    $endOffset = strpos($source, $end, $startOffset);
    if ($endOffset === false) {
        return '';
    }

    return substr($source, $startOffset, $endOffset - $startOffset);
};

$primaryQuery = $between($view, '$prospects = [];', "try {\n    \$labelStmt");
$tbody = $between($view, '<tbody id="prospects-grid-body"', '</tbody>');
$pagination = $between($view, '<?php if ($prospectsListError === null): ?>', '<div id="prospect-modal"');

/** @return array{error:?string,items:array<int,array<string,mixed>>,total:int} */
$runPrimaryQueryFixture = static function (PDO $fixturePdo) use ($primaryQuery): array {
    $pdo = $fixturePdo;
    $search = '';
    $filter_type = '';
    $filter_status = '';
    $filter_created_from = '';
    $filter_created_to = '';
    $filter_converted_from = '';
    $filter_converted_to = '';
    $filter_label_id = 0;
    $filter_links = '';
    $cursor_mode = false;
    $cursor_created_at = '';
    $cursor_id = 0;
    $cursor_dir = 'next';
    $perPage = 50;
    $offset = 0;

    eval($primaryQuery);

    return [
        'error' => $prospectsListError,
        'items' => $prospects,
        'total' => $prospectsTotal,
    ];
};

$emptyFixture = new PDO('sqlite::memory:');
$emptyFixture->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$emptyFixture->exec("CREATE TABLE prospects (id INTEGER PRIMARY KEY, name TEXT, phone TEXT, email TEXT, dni TEXT, prospect_type TEXT, status TEXT, created_at TEXT, converted_at TEXT)");
$emptyFixture->exec('CREATE TABLE prospect_label_assignments (prospect_id INTEGER, label_id INTEGER)');
$emptyFixture->exec('CREATE TABLE prospect_company_client_links (company_prospect_id INTEGER)');
$emptyFixture->exec('CREATE TABLE prospect_company_prospect_links (company_prospect_id INTEGER)');
$emptyResult = $runPrimaryQueryFixture($emptyFixture);

$failureFixture = new PDO('sqlite::memory:');
$failureFixture->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$failureResult = $runPrimaryQueryFixture($failureFixture);

$assert(
    str_contains($view, '$prospectsListError = null;'),
    'El listado inicializa explícitamente el estado de error antes de consultar prospectos.'
);
$assert(
    $primaryQuery !== ''
        && str_contains($primaryQuery, 'catch (PDOException $e)')
        && str_contains($primaryQuery, "error_log('Error al listar prospectos: ' . \$e->getMessage());")
        && str_contains($primaryQuery, "\$prospectsListError = 'No se pudo cargar el listado de prospectos. Inténtalo de nuevo.';"),
    'El fallo PDO queda registrado y establece un mensaje genérico de listado.'
);
$assert(
    $emptyResult['error'] === null
        && $emptyResult['items'] === []
        && $emptyResult['total'] === 0,
    'El bloque primario real conserva un vacío legítimo en un fixture SQLite aislado.'
);
$assert(
    $failureResult['error'] === 'No se pudo cargar el listado de prospectos. Inténtalo de nuevo.'
        && $failureResult['items'] === []
        && $failureResult['total'] === 0,
    'El mismo bloque primario real distingue en SQLite una consulta fallida de un vacío legítimo.'
);
$assert(
    $tbody !== ''
        && str_contains($tbody, '<?php if ($prospectsListError !== null): ?>')
        && str_contains($tbody, "'data-prospects-list-error' => '1'")
        && str_contains($tbody, "'kind' => 'error'")
        && str_contains($tbody, "'tone' => 'danger'")
        && str_contains($coreStatePartial, "\$defaultRole = \$kind === 'error' ? 'alert' : 'status'")
        && str_contains($coreStatePartial, "'aria-live' => \$ariaLive")
        && str_contains($tbody, '<?php elseif (empty($prospects)): ?>'),
    'El render de error precede al vacío legítimo y delega accesibilidad a CoreStates.'
);
$assert(
    $tbody !== ''
        && str_contains($tbody, "\$search !== '' || \$filter_type !== '' || \$filter_status !== '' || \$filter_created_from !== '' || \$filter_created_to !== '' || \$filter_converted_from !== '' || \$filter_converted_to !== '' || \$filter_label_id > 0 || \$filter_links !== ''")
        && str_contains($tbody, "'kind' => \$prospectsHasActiveFilters ? 'no_results' : 'empty'")
        && str_contains($tbody, 'No se encontraron prospectos con los filtros actuales.')
        && str_contains($tbody, 'Sin prospectos registrados.'),
    'El vacío legítimo sigue distinguiendo filtros sin coincidencias de una lista inicialmente vacía mediante CoreStates.'
);
$assert(
    $primaryQuery !== ''
        && substr_count($primaryQuery, '$e->getMessage()') === 1
        && str_contains($primaryQuery, "error_log('Error al listar prospectos: ' . \$e->getMessage());")
        && !str_contains($tbody, '$e->getMessage()'),
    'El detalle PDO permanece solo en el log y nunca llega al HTML de la tabla.'
);
$assert(
    $pagination !== ''
        && str_contains($pagination, '<?php if ($prospectsListError === null): ?>')
        && str_contains($pagination, 'prospects-count-summary')
        && str_contains($pagination, 'Anterior')
        && str_contains($pagination, 'Siguiente'),
    'Conteos y paginación se ocultan cuando la consulta falla sin alterar sus contratos normales.'
);
$assert(
    preg_match('/<\?php if \(\$prospectsListError === null\): \?>\s*<div id="prospects-grid-empty-by-columns"/', $view) === 1
        && str_contains($view, 'No hay registros visibles con los filtros de columnas.')
        && str_contains($view, "'class' => 'core-state--compact'"),
    'El estado vacío de columnas tampoco se presenta cuando la consulta principal falló.'
);
$assert(
    str_contains($view, 'data-core-list="prospectos"')
        && str_contains($view, 'data-core-list-contract="v1"')
        && (str_contains($view, 'data-core-list-toggle="filters"') || str_contains($view, 'core_table_filters_popover.php'))
        && str_contains($view, 'data-core-list-toggle="columns"')
        && str_contains($view, 'core_table_filters_popover.php')
        && str_contains($view, "'data-core-list-panel' => 'columns'")
        && str_contains($view, 'router.php?view=prospectos&modo=lista'),
    'CoreList, filtros y rutas principales del listado de prospectos se conservan.'
);

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
