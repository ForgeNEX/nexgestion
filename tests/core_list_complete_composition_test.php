<?php
declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';
// El partial compone botones con la primitiva de `helpers.php`; sin cargarla,
// la composición muere con `undefined function ui_button_classes()`.
require_once __DIR__ . '/../helpers.php';

use App\UI\List\ListColumn;
use App\UI\List\CoreListUrlBuilder;
use App\UI\List\ListAction;
use App\UI\List\ListDefinition;
use App\UI\List\ListFilter;
use App\UI\List\ListNavigation;
use App\UI\List\ListPagination;
use App\UI\List\ListResult;
use App\UI\List\ListSearch;
use App\UI\List\ListSort;
use App\UI\List\ListState;
use App\UI\List\ListSurface;

if (!function_exists('s')) {
    function s(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$definition = new ListDefinition(
    'complete_orders',
    'Pedidos completos',
    [
        new ListColumn('selection', 'Selección', static fn(array $row): string => '', configurable: false),
        new ListColumn('reference', 'Referencia', static fn(array $row): string => htmlspecialchars((string) ($row['reference'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), sortValues: ['asc' => 'reference_asc']),
        ListColumn::text('customer', 'Cliente', 'customer'),
        ListColumn::text('internal', 'Interno', 'internal', false),
    ],
    [new ListFilter('status', 'Estado', 'select', ['open' => 'Abierto'])],
    rowActions: [new ListAction('open', 'Abrir', attributes: static fn(array $row): array => ['href' => 'admin.php?view=complete_orders&id=' . (int) $row['id']])],
    search: ListSearch::server('q', 'Buscar pedido o cliente...', ['reference', 'customer'], 350),
    sort: new ListSort(['created_desc' => 'Recientes', 'reference_asc' => 'Referencia'], 'created_desc'),
    pagination: ListPagination::paged([10, 25, 50], 25),
    navigation: new ListNavigation(
        'router.php?view=complete_orders',
        'admin.php?view=complete_orders',
        '#main-content'
    ),
    surface: new ListSurface('complete_orders', 'core-list:complete-orders', 'v2')
);
$state = new ListState(
    search: 'ACME',
    filters: ['status' => 'open'],
    sort: 'created_desc',
    page: 2,
    perPage: 25
);
$result = new ListResult(
    [['id' => 41, 'reference' => 'PO-41', 'customer' => 'ACME', 'internal' => 'privado']],
    31,
    'No hay pedidos.'
);
$urls = new CoreListUrlBuilder($definition, $state);
$assert(
    $urls->endpoint(['page' => 1]) === 'router.php?view=complete_orders&q=ACME&status=open&sort=created_desc&per_page=25&page=1',
    'El constructor conserva la ruta y normaliza el estado en una sola URL'
);
$assert(
    $urls->pushUrl(['status' => null, 'page' => 1]) === 'admin.php?view=complete_orders&q=ACME&sort=created_desc&per_page=25&page=1',
    'El constructor puede limpiar un filtro sin perder el resto del estado'
);

$coreListDefinition = $definition;
$coreListState = $state;
$coreListResult = $result;
$coreListFilterControlsHtml = '<label>Estado<select name="status"><option value="open" selected>Abierto</option></select></label>';
$coreListRowsHtml = '<tr data-core-list-row="41"><td data-core-list-column="selection"><input type="checkbox" data-core-list-bulk-select value="41"></td><td data-core-list-column="reference">PO-41</td><td data-core-list-column="customer">ACME</td><td data-core-list-column="internal">privado</td></tr>';
$coreListFeedbackHtml = '<p aria-live="polite">Listado actualizado.</p>';
$coreListUtilityActionsHtml = '<button type="button" data-orders-tags-manage title="Gestionar etiquetas" aria-label="Gestionar etiquetas">Etiquetas</button>';
$coreListSurfaceExtraAttributes = ['data-core-list-bulk-total' => '31'];
$coreListTableBodyAttributes = ['id' => 'complete-orders-body', 'data-auto-animate' => '1'];

ob_start();
include __DIR__ . '/../views/partials/core_list_complete.php';
$html = (string) ob_get_clean();

$assert(substr_count($html, 'data-core-list="complete_orders"') === 1, 'El compositor crea una sola raíz CoreList');
$assert(str_contains($html, 'data-core-list-contract="v2"'), 'La composición declara el contrato completo v2');
$assert(str_contains($html, 'data-ds-component="core-list-surface"'), 'La composición reutiliza la superficie canónica');
$assert(str_contains($html, 'data-core-list-endpoint="router.php?view=complete_orders"'), 'La raíz publica el endpoint de navegación');
$assert(str_contains($html, 'data-core-list-push-url="admin.php?view=complete_orders"'), 'La raíz publica la URL canónica');
$assert(str_contains($html, 'data-core-list-bulk-total="31"'), 'El dominio puede declarar el total autorizado para selección masiva.');
$assert(str_contains($html, 'data-core-list-sort-preferences="core-list:complete-orders:sort"') && str_contains($html, 'data-core-list-sort-asc-value="reference_asc"'), 'El compositor publica preferencias y destinos de orden declarados por columna.');
$assert(str_contains($html, 'data-core-list-sort-asc-url="router.php?view=complete_orders&amp;q=ACME&amp;status=open&amp;sort=reference_asc&amp;per_page=25&amp;page=1"') && str_contains($html, 'aria-sort="none"'), 'Ordenar por cabecera conserva filtros y reinicia la paginación declarada.');
$assert(str_contains($html, 'data-core-list-column="selection"') && !str_contains($html, 'data-core-list-column-toggle="selection"'), 'El compositor conserva la selección estructural sin publicarla como columna configurable.');

$coreListRowsHtml = '';
$coreListRowsMode = 'columns';
ob_start();
include __DIR__ . '/../views/partials/core_list_complete.php';
$columnsHtml = (string) ob_get_clean();
$assert(
    str_contains($columnsHtml, 'data-core-list-row="41"')
        && str_contains($columnsHtml, 'data-core-list-column="reference"')
        && str_contains($columnsHtml, '>PO-41</td>'),
    'El modo columns construye filas y celdas desde ListColumn sin HTML local.'
);
$assert(
        str_contains($columnsHtml, 'data-core-list-presentation="standard"')
        && str_contains($columnsHtml, 'data-core-list-column="actions"')
        && preg_match('/data-core-list-column="actions"[^>]*>\s*Acciones\s*<\/th>/', $columnsHtml) === 1
        && str_contains($columnsHtml, 'data-core-list-action="open"')
        && str_contains($columnsHtml, 'href="admin.php?view=complete_orders&amp;id=41"'),
    'El modo columns declara la receta estándar y alinea cabecera, celda y fallback de acciones.'
);

$assert(str_contains($html, 'data-core-list-toolbar-region="leading"'), 'El buscador persistente ocupa la región inicial');
$assert(str_contains($html, 'data-core-list-search="server"'), 'El buscador declara su estrategia');
$assert(str_contains($html, 'name="q" value="ACME"'), 'El buscador refleja el estado normalizado');
$assert(str_contains($html, 'type="hidden" name="view" value="complete_orders"'), 'Los formularios conservan los parámetros base sin depender de JavaScript');
$assert(str_contains($html, 'data-core-list-navigation-form="1"'), 'Los formularios declaran sincronización con la URL canónica');
$assert(str_contains($html, 'data-core-list-reset-push-url="admin.php?view=complete_orders"'), 'Restablecer conserva la URL canónica de la vista');
$assert(str_contains($html, 'data-core-list-search-debounce="350"'), 'El buscador publica su debounce contractual');
$assert(str_contains($html, 'sm:w-[420px]'), 'El buscador completo conserva un ancho legible sin invadir las acciones');

/*
 * LA PIEL DE LOS CONTROLES DEL COMPOSITOR SALE DE LA PRIMITIVA, Y SE COMPRUEBA
 * AQUI PORQUE EN NINGUN OTRO SITIO SE PUEDE.
 *
 * `views/partials/core_list_complete.php` no escribe marcado: lo CONCATENA en
 * cadenas PHP. Por eso su instantanea en
 * `tests/ui_field_form_signature_parity_test.php` sale VACIA -el extractor lee
 * el fuente y ahi no hay ninguna etiqueta suelta que leer- y el fichero no
 * entra en aquel manifiesto. Quien puede mirar el resultado es esta prueba,
 * que rinde el compositor entero y compara el HTML.
 *
 * Son los tres controles que el compositor pone en TODA lista del CRM -el
 * buscador, el `<select>` de orden y el de tamano de pagina- mas la casilla de
 * cada columna configurable. Si un dia alguien les devuelve una cadena de
 * utilidades escrita a mano, aqui se ve.
 */
$assert(
    preg_match_all('/<(?:input|select)\b[^>]*\bclass="(?:[^"]*\s)?ui-field(?:\s|")/', $html) >= 3,
    'El buscador, el orden y el tamano de pagina del compositor llevan la piel de la primitiva.'
);
$assert(
    !preg_match('/<(?:input|select)\b[^>]*\bclass="[^"]*\b(?:rounded-md|border-secondary|bg-surface|h-9|h-10)\b/', $html),
    'Ningun control del compositor vuelve a escribir su caja a mano.'
);

$filtersPosition = strpos($html, 'data-core-list-control="filters"');
$utilityPosition = strpos($html, 'data-orders-tags-manage');
$sortPosition = strpos($html, 'data-core-list-control="sort"');
$columnsPosition = strpos($html, 'data-core-list-control="columns"');
$resetPosition = strpos($html, 'data-core-list-reset');
$assert(
    $utilityPosition !== false
        && $filtersPosition !== false
        && $sortPosition !== false
        && $columnsPosition !== false
        && $resetPosition !== false
        && $utilityPosition < $filtersPosition
        && $filtersPosition < $sortPosition
        && $sortPosition < $columnsPosition
        && $columnsPosition < $resetPosition,
    'El toolbar sitúa las utilidades del dominio antes de Filtros, Orden, Columnas y Restablecer'
);
$assert(str_contains($html, 'data-orders-tags-manage') && str_contains($html, 'Gestionar etiquetas'), 'El compositor admite una utilidad opcional de etiquetas sin asumir su mutación.');
$assert(str_contains($html, 'data-core-list-panel="filters"'), 'Los controles de dominio quedan dentro del popover canónico');
$assert(str_contains($html, 'data-core-list-filter-debounce="350"'), 'Los filtros del popover se aplican en vivo con debounce declarado');
$assert(str_contains($html, 'data-core-list-filter-clear="1"'), 'Limpiar filtros conserva el contexto del popover CoreList');
$assert(!str_contains($html, '>Aplicar</button>'), 'El popover no requiere una acción Aplicar para filtrar');
$assert(str_contains($html, 'max-w-[calc(100vw-2rem)]'), 'El popover de filtros queda limitado por el viewport');
$assert(str_contains($html, '<form') && str_contains($html, 'name="status"'), 'El compositor aporta el formulario GET de filtros');
$assert(str_contains($html, 'name="sort"'), 'El orden se genera desde la whitelist declarada');
$assert(str_contains($html, 'data-core-list-panel="columns"'), 'El compositor genera el panel de columnas');
$assert(str_contains($html, 'data-ds-component="table-columns-popover"'), 'Las columnas se componen como popover del toolbar');
$assert(!str_contains($html, 'data-core-list-region="columns"'), 'El panel de columnas no ocupa una fila independiente de la superficie');
$assert(str_contains($html, 'data-core-list-column-toggle="internal"'), 'El panel incluye incluso columnas ocultas por defecto');

$assert(str_contains($html, 'data-core-list-row="41"'), 'La tabla renderiza las filas autorizadas del resultado');
$assert(str_contains($html, 'px-4 py-4 label-mono text-secondary'), 'El compositor aporta ritmo visual base a todas las cabeceras v2');
$assert(str_contains($html, 'id="complete-orders-body"') && str_contains($html, 'data-auto-animate="1"'), 'El dominio puede conservar atributos estables en el cuerpo de tabla');
$assert(str_contains($html, 'PO-41') && str_contains($html, 'ACME'), 'La tabla usa los renderizadores declarados');
$assert(str_contains($html, 'Mostrando 26-26 de 31'), 'El footer calcula el rango real de filas paginadas');
$assert(str_contains($html, 'name="per_page"'), 'El footer genera el selector por página');
$assert(str_contains($html, 'data-core-list-page="previous"'), 'El footer genera navegación anterior');

$nestedFilterFormRejected = false;
try {
    $coreListFilterControlsHtml = '<form><input name="status"></form>';
    ob_start();
    include __DIR__ . '/../views/partials/core_list_complete.php';
    ob_end_clean();
} catch (InvalidArgumentException) {
    $nestedFilterFormRejected = true;
    if (ob_get_level() > 0) {
        ob_end_clean();
    }
}
$assert($nestedFilterFormRejected, 'CoreList v2 rechaza formularios de filtros compuestos por el dominio');

$nestedUtilityFormRejected = false;
try {
    $coreListFilterControlsHtml = '<label>Estado<select name="status"><option value="open">Abierto</option></select></label>';
    $coreListUtilityActionsHtml = '<form><button type="submit">Etiquetas</button></form>';
    ob_start();
    include __DIR__ . '/../views/partials/core_list_complete.php';
    ob_end_clean();
} catch (InvalidArgumentException) {
    $nestedUtilityFormRejected = true;
    if (ob_get_level() > 0) {
        ob_end_clean();
    }
}
$assert($nestedUtilityFormRejected, 'CoreList v2 rechaza formularios anidados en las utilidades del dominio');
$coreListUtilityActionsHtml = '';

$coreListDefinition = new ListDefinition(
    'cursor_events',
    'Eventos por cursor',
    [ListColumn::text('title', 'Título', 'title')],
    search: ListSearch::disabled('La fuente no permite búsqueda.'),
    sort: ListSort::disabled('La fuente define el orden.'),
    pagination: ListPagination::cursor([10, 25], 10),
    navigation: new ListNavigation('router.php?view=cursor_events', 'admin.php?view=cursor_events'),
    surface: new ListSurface('cursor_events', contractVersion: 'v2')
);
$coreListState = new ListState(perPage: 10, cursor: 'current-token', cursorDirection: 'next');
$coreListResult = new ListResult(
    [['id' => 1, 'title' => 'Evento']],
    8,
    hasMore: true,
    nextCursor: 'next-token',
    previousCursor: 'previous-token'
);
$coreListFilterControlsHtml = '';
$coreListRowsHtml = '';
$coreListSurfaceExtraAttributes = [];
$coreListTableBodyAttributes = [];
ob_start();
include __DIR__ . '/../views/partials/core_list_complete.php';
$cursorHtml = (string) ob_get_clean();
$assert(str_contains($cursorHtml, 'cursor=previous-token'), 'La composición soporta navegación al cursor anterior');
$assert(str_contains($cursorHtml, 'cursor=next-token'), 'La composición soporta navegación al cursor siguiente');
$assert(str_contains($cursorHtml, 'cursor_dir=prev'), 'La composición declara la dirección del cursor anterior');
$assert(str_contains($cursorHtml, 'cursor_dir=next'), 'La composición declara la dirección del cursor siguiente');
$assert(str_contains($cursorHtml, 'name="per_page"'), 'La paginación por cursor conserva tamaños permitidos');
$assert(str_contains($cursorHtml, 'Mostrando 1+ resultados'), 'La paginación por cursor no presenta como total un conteo parcial.');

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
