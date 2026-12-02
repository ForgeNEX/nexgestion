<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$source = (string) file_get_contents($root . '/views/extracciones.php');
$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$assert(preg_match("/new ListDefinition\\(\\s*'extraction-records'/", $source) === 1, 'Extracciones declara el listado completo de registros.');
$assert(preg_match("/new ListDefinition\\(\\s*'extraction-batches'/", $source) === 1, 'Extracciones declara el listado completo de lotes.');
$assert(substr_count($source, "contractVersion: 'v2'") >= 2, 'Ambas superficies usan el contrato CoreList v2.');
$assert(substr_count($source, 'new ListState(') >= 2 && substr_count($source, 'new ListResult(') >= 2, 'Cada lista separa estado y resultado.');
$assert(substr_count($source, "include __DIR__ . '/partials/core_list_complete.php';") >= 2, 'Ambas listas delegan el chrome al compositor canónico.');
$assert(!str_contains($source, 'core_table_toolbar.php') && !str_contains($source, 'core_table_footer.php'), 'Extracciones no conserva chrome manual v1.');
$assert(!str_contains($source, 'extractions-grid-filter') && !str_contains($source, 'extractions-grid-sort') && !str_contains($source, 'data-ex-col-toggle'), 'Extracciones elimina filtros, orden y columnas locales.');
$assert(str_contains($source, 'extractions-select-all') && str_contains($source, 'extractions-bulk-bar'), 'Extracciones conserva selección y acciones masivas del dominio.');
$assert(!str_contains($source, 'xl:grid-cols-4') || !str_contains($source, 'grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4'), 'Los siete filtros no fuerzan cuatro columnas dentro del popover.');
$assert(!str_contains($source, '>Actualizar tabla</button>'), 'La cabecera elimina la recarga redundante con la navegación viva de CoreList.');
$assert(!str_contains($source, 'space-y-3 rounded-xl border border-secondary/15 bg-surface p-4'), 'La selección masiva no crea una superficie duplicada sobre CoreList.');
$assert(str_contains($source, 'data-extractions-list-summary'), 'Navegación y métricas comparten una franja compacta de contexto.');
$assert(!str_contains($source, '<section class="grid overflow-hidden rounded-xl border border-secondary/10 bg-surface md:grid-cols-4'), 'Las métricas no ocupan una tarjeta completa antes de la tabla.');
$assert(substr_count($source, "\$coreListSurfaceClass = 'space-y-2';") >= 2, 'Registros y Lotes usan la densidad compacta disponible en CoreList.');
$assert(str_contains($source, 'data-ex-action="manage"') && str_contains($source, 'data-ex-action="create-lead"'), 'Extracciones conserva sus acciones de fila.');
$assert(str_contains($source, ':q_business') && str_contains($source, ':q_batch') && str_contains($source, ':q_phone'), 'La búsqueda usa marcadores PDO portables.');
$assert(str_contains($source, "ListSearch::disabled('Los lotes se consultan como inventario operativo completo.')"), 'Lotes declara explícitamente que no ofrece búsqueda.');
$assert(str_contains($source, "ListPagination::disabled('El inventario de lotes ya está limitado por la consulta operativa.')"), 'Lotes declara explícitamente que no pagina.');
$assert(str_contains($source, '__extractionsViewAbortController') && str_contains($source, '{ signal: extractionViewSignal }'), 'Los listeners documentales se reemplazan de forma idempotente tras HTMX.');
$assert(substr_count($source, 'window.CRMECharts.autoMount(root);') === 1, 'Extracciones monta sus gráficos una sola vez por fragmento.');

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
