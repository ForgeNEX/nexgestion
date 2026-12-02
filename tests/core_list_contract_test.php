<?php
declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../helpers.php';

use App\UI\List\CoreListRenderer;
use App\UI\List\ListAction;
use App\UI\List\ListColumn;
use App\UI\List\ListDefinition;
use App\UI\List\ListNavigation;
use App\UI\List\ListPagination;
use App\UI\List\ListResult;
use App\UI\List\ListSearch;
use App\UI\List\ListSort;
use App\UI\List\ListState;
use App\UI\List\ListSurface;

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$definition = new ListDefinition(
    'contract_test',
    'Contrato de prueba',
    [
        ListColumn::text('name', 'Nombre', 'name'),
        ListColumn::text('internal', 'Interno', 'internal', false),
    ],
    [],
    [
        new ListAction('open', 'Abrir', static fn(array $row): bool => !empty($row['allowed']), static fn(array $row): array => ['data-id' => (string) ($row['id'] ?? '')], icon: 'external-link'),
    ]
);

$renderer = new CoreListRenderer();
$html = $renderer->renderTable($definition, [
    ['id' => 10, 'name' => '<script>alert(1)</script>', 'internal' => 'hidden', 'allowed' => true],
    ['id' => 11, 'name' => 'Bloqueado', 'internal' => 'hidden', 'allowed' => false],
]);

$assert(str_contains($html, '&lt;script&gt;alert(1)&lt;/script&gt;'), 'Escapa celdas de texto por defecto');
$assert(!str_contains($html, 'data-core-list-column="internal"'), 'Respeta columnas ocultas por defecto');
$assert(substr_count($html, 'data-core-list-action="open"') === 1, 'Condiciona acciones de fila por callback');
$assert(str_contains($html, 'data-core-list-actions="1"'), 'Agrupa acciones de fila con contrato comun');
$assert(str_contains($html, 'data-core-icon="external-link"'), 'Renderiza acciones de icono compatibles con CoreIcons');

$linkActionDefinition = new ListDefinition(
    'link_action',
    'Acción enlace',
    [ListColumn::text('name', 'Nombre', 'name')],
    [],
    [new ListAction('edit', 'Editar', attributes: static fn(array $row): array => ['href' => (string) $row['href'], 'hx-get' => (string) $row['route'], 'hx-target' => '#main-content'])]
);
$linkActionHtml = $renderer->renderTable($linkActionDefinition, [['id' => 12, 'name' => 'Habitación 1', 'href' => 'admin.php?view=rooms&id=12', 'route' => 'router.php?view=rooms&id=12']]);
$assert(str_contains($linkActionHtml, '<a data-core-list-action="edit"') && str_contains($linkActionHtml, 'href="admin.php?view=rooms&amp;id=12"') && str_contains($linkActionHtml, 'hx-get="router.php?view=rooms&amp;id=12"'), 'Una ListAction con href conserva el enlace HTML y la navegación HTMX declarados por el dominio.');

$postActionDefinition = new ListDefinition(
    'post_action',
    'Acción POST',
    [ListColumn::text('name', 'Nombre', 'name')],
    [],
    [ListAction::post(
        'checkin',
        'Check-in',
        static fn(array $row): array => ['action' => 'router.php?view=stays&action=checkin', 'hx-post' => 'router.php?view=stays&action=checkin', 'hx-target' => '#main-content', 'hx-confirm' => '¿Confirmar?'],
        static fn(array $row): array => ['id' => (int) ($row['id'] ?? 0)],
        static fn(array $row): bool => !empty($row['can_checkin'])
    )]
);
$postActionHtml = $renderer->renderTable($postActionDefinition, [['id' => 13, 'name' => 'Reserva 13', 'can_checkin' => true]]);
$assert(str_contains($postActionHtml, '<form method="post" data-core-list-action-form="checkin"') && str_contains($postActionHtml, 'action="router.php?view=stays&amp;action=checkin"') && str_contains($postActionHtml, 'hx-post="router.php?view=stays&amp;action=checkin"') && str_contains($postActionHtml, 'name="id" value="13"') && str_contains($postActionHtml, '<button type="submit" data-core-list-action="checkin"'), 'ListAction::post conserva fallback POST, campos ocultos y atributos HTMX declarados por el dominio.');

$typedDefinition = new ListDefinition(
    'typed_cells',
    'Celdas tipadas',
    [
        ListColumn::meta('contact', 'Contacto', 'name', 'email'),
        ListColumn::badge('status', 'Estado', 'status', 'emerald'),
        ListColumn::entity(
            'customer',
            'Cliente',
            'customer_name',
            'customer_type',
            'customer_id',
            static fn(array $row): array => ['hx-get' => (string) ($row['customer_url'] ?? ''), 'hx-target' => '#main-content']
        ),
    ]
);
$typedHtml = $renderer->renderTable($typedDefinition, [[
    'id' => 21,
    'name' => 'Ada',
    'email' => 'ada@example.test',
    'status' => 'Activo',
    'customer_name' => 'ACME',
    'customer_type' => 'client',
    'customer_id' => 7,
    'customer_url' => 'router.php?view=clientes&modo=detalle&id=7',
]]);
$assert(str_contains($typedHtml, 'data-core-list-cell="meta"') && str_contains($typedHtml, 'ada@example.test'), 'Meta compone jerarquía primaria/secundaria desde datos declarados.');
// El color de la insignia ya no es un matiz de Tailwind: sale del token
// semántico del tema (ver helpers.php, ui_badge_tone_classes()). Lo que este
// contrato fija sigue siendo lo mismo -que la columna badge delega en el
// renderer de insignias en vez de pintar su propio marcado-, sólo cambia la
// huella que deja.
$assert(str_contains($typedHtml, '>Activo</span>') && str_contains($typedHtml, 'bg-[var(--ds-semantic-status-success-surface,'), 'Badge reutiliza el renderer de badges existente.');
$assert(str_contains($typedHtml, 'data-core-hover-card="1"') && str_contains($typedHtml, 'data-hover-entity-type="client"') && str_contains($typedHtml, 'data-hover-entity-id="7"'), 'Entity reutiliza el contrato transversal de Hover Card.');
$assert(str_contains($typedHtml, 'hx-get="router.php?view=clientes&amp;modo=detalle&amp;id=7"') && str_contains($typedHtml, '<button type="button" data-core-list-cell="entity"'), 'Entity conserva la navegación que autoriza el dominio sin inventar rutas.');

$entityFallbackHtml = $renderer->renderTable(
    new ListDefinition('entity_fallback', 'Entidad sin vínculo', [ListColumn::entity('customer', 'Cliente', 'customer_name', 'customer_type', 'customer_id')]),
    [['id' => 22, 'customer_name' => '<sin relación>', 'customer_type' => '', 'customer_id' => 0]]
);
$assert(str_contains($entityFallbackHtml, '<span data-core-list-cell="entity">&lt;sin relación&gt;</span>') && !str_contains($entityFallbackHtml, 'data-core-hover-card="1"'), 'Entity no activa interacción ni inventa una entidad cuando faltan tipo o id.');

$empty = $renderer->renderTable($definition, []);
$assert(str_contains($empty, 'No hay resultados.'), 'Renderiza estado vacio');
$assert($definition->resolvedPreferencesKey() === 'core-list:contract_test', 'Genera clave de preferencias estable');
$assert(str_contains($html, 'data-core-list-contract="v1"'), 'El renderer declara la version del contrato');

$surface = new ListSurface('external_orders', 'module_external_orders_v1');
$assert($surface->rootAttributes()['data-core-list-preferences'] === 'module_external_orders_v1', 'La superficie permite preferencias de modulo externo');
$assert($surface->toggleAttributes('filters')['data-core-list-toggle'] === 'filters', 'La superficie declara toggle de filtros');
$assert($surface->panelAttributes('columns')['data-core-list-panel'] === 'columns', 'La superficie declara panel de columnas');
$assert($surface->columnToggleAttributes('status')['data-core-list-column-toggle'] === 'status', 'La superficie declara toggle de columna');

$structuralColumn = new ListColumn('selection', 'Selección', static fn(array $row): string => '', configurable: false);
$assert($structuralColumn->configurable === false, 'Una columna estructural puede quedar fuera de las preferencias de columnas');
$sortableColumn = new ListColumn('reference', 'Referencia', static fn(array $row): string => '', sortValues: ['asc' => 'reference_asc']);
$assert($sortableColumn->isSortable() && $sortableColumn->sortValues['asc'] === 'reference_asc', 'Una columna puede declarar un valor de orden autorizado de forma opt-in.');

$completeDefinition = new ListDefinition(
    'complete_orders',
    'Pedidos completos',
    [$sortableColumn],
    [new \App\UI\List\ListFilter('status', 'Estado', 'select', ['open' => 'Abierto'])],
    search: ListSearch::server('q', 'Buscar pedidos...', ['reference', 'customer'], 350),
    sort: new ListSort(['created_desc' => 'Recientes', 'reference_asc' => 'Referencia'], 'created_desc'),
    pagination: ListPagination::paged([10, 25, 50], 25),
    navigation: new ListNavigation(
        'router.php?view=complete_orders',
        'admin.php?view=complete_orders',
        '#main-content'
    ),
    surface: new ListSurface('complete_orders', 'core-list:complete-orders', 'v2')
);
$completeState = new ListState(
    search: 'ACME',
    filters: ['status' => 'open'],
    sort: 'created_desc',
    page: 2,
    perPage: 25
);
$completeDefinition->assertState($completeState);
$completeResult = new ListResult(
    [['id' => 41, 'reference' => 'PO-41']],
    31,
    'No hay pedidos.'
);

$assert($completeDefinition->isCompleteContract(), 'CoreList v2 exige y reconoce el contrato completo');
$assert($completeDefinition->search?->strategy === 'server', 'El contrato declara la estrategia de búsqueda');
$assert($completeDefinition->sort?->accepts('reference_asc') === true, 'El orden se limita a opciones declaradas');
$assert($completeDefinition->pagination?->acceptsPerPage(25) === true, 'La paginación limita tamaños permitidos');
$assert($completeDefinition->navigation?->target === '#main-content', 'La navegación declara el fragmento HTMX');
$assert($completeResult->total === 31 && count($completeResult->rows) === 1, 'El resultado separa filas autorizadas y total');

$undeclaredColumnSortRejected = false;
try {
    new ListDefinition(
        'invalid_column_sort',
        'Orden de columna inválido',
        [new ListColumn('reference', 'Referencia', static fn(array $row): string => '', sortValues: ['desc' => 'reference_desc'])],
        search: ListSearch::disabled('Prueba.'),
        sort: new ListSort(['reference_asc' => 'Referencia'], 'reference_asc'),
        pagination: ListPagination::disabled('Prueba.'),
        navigation: new ListNavigation('router.php?view=invalid_column_sort', 'admin.php?view=invalid_column_sort'),
        surface: new ListSurface('invalid_column_sort', contractVersion: 'v2')
    );
} catch (InvalidArgumentException) {
    $undeclaredColumnSortRejected = true;
}
$assert($undeclaredColumnSortRejected, 'CoreList rechaza una cabecera cuyo valor de orden no pertenece a ListSort.');

$invalidStateRejected = false;
try {
    $completeDefinition->assertState(new ListState(filters: ['unknown' => 'x'], sort: 'invented', page: 1, perPage: 500));
} catch (InvalidArgumentException) {
    $invalidStateRejected = true;
}
$assert($invalidStateRejected, 'CoreList v2 rechaza filtros, orden y tamaño fuera del contrato');

$invalidFilterValueRejected = false;
try {
    $completeDefinition->assertState(new ListState(filters: ['status' => 'closed'], sort: 'created_desc', page: 1, perPage: 25));
} catch (InvalidArgumentException) {
    $invalidFilterValueRejected = true;
}
$assert($invalidFilterValueRejected, 'CoreList v2 rechaza valores fuera de la whitelist de un filtro');

$invalidCursorDirectionRejected = false;
try {
    new ListState(cursorDirection: 'sideways');
} catch (InvalidArgumentException) {
    $invalidCursorDirectionRejected = true;
}
$assert($invalidCursorDirectionRejected, 'CoreList rechaza direcciones de cursor fuera de next/prev');

$pageCursorDirectionRejected = false;
try {
    $completeDefinition->assertState(new ListState(sort: 'created_desc', page: 1, perPage: 25, cursorDirection: 'prev'));
} catch (InvalidArgumentException) {
    $pageCursorDirectionRejected = true;
}
$assert($pageCursorDirectionRejected, 'La paginación por página no admite dirección de cursor');

$incompleteV2Rejected = false;
try {
    new ListDefinition(
        'incomplete_orders',
        'Pedidos incompletos',
        [ListColumn::text('reference', 'Referencia', 'reference')],
        surface: new ListSurface('incomplete_orders', contractVersion: 'v2')
    );
} catch (InvalidArgumentException) {
    $incompleteV2Rejected = true;
}
$assert($incompleteV2Rejected, 'Una superficie v2 no admite omitir capacidades obligatorias');

$explicitExceptions = new ListDefinition(
    'static_catalog',
    'Catálogo estático',
    [ListColumn::text('name', 'Nombre', 'name')],
    search: ListSearch::disabled('El catálogo contiene menos de cinco filas fijas.'),
    sort: ListSort::disabled('El orden de dominio es inmutable.'),
    pagination: ListPagination::disabled('El conjunto completo siempre se renderiza.'),
    navigation: new ListNavigation('router.php?view=static_catalog', 'admin.php?view=static_catalog'),
    surface: new ListSurface('static_catalog', contractVersion: 'v2')
);
$explicitExceptions->assertState(new ListState());
$assert($explicitExceptions->isCompleteContract(), 'Las excepciones explícitas también completan el contrato v2');

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
