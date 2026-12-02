<?php
/**
 * Compositor canónico CoreList v2.
 *
 * El dominio entrega definición, estado, resultado y, si existen filtros,
 * únicamente sus controles internos. Este parcial posee todo el chrome.
 */

use App\UI\List\CoreListRenderer;
use App\UI\List\CoreListUrlBuilder;
use App\UI\List\ListDefinition;
use App\UI\List\ListResult;
use App\UI\List\ListState;

if (!isset($coreListDefinition) || !$coreListDefinition instanceof ListDefinition) {
    throw new InvalidArgumentException('CoreList completo requiere una definición válida.');
}
if (!isset($coreListState) || !$coreListState instanceof ListState) {
    throw new InvalidArgumentException('CoreList completo requiere un estado normalizado.');
}
if (!isset($coreListResult) || !$coreListResult instanceof ListResult) {
    throw new InvalidArgumentException('CoreList completo requiere un resultado autorizado.');
}
if (!$coreListDefinition->isCompleteContract()) {
    throw new InvalidArgumentException('El compositor completo solo admite CoreList v2.');
}
$coreListDefinition->assertState($coreListState);

$coreListFilterControlsHtml = trim((string) ($coreListFilterControlsHtml ?? ''));
$coreListRowsHtml = trim((string) ($coreListRowsHtml ?? ''));
$coreListRowsMode = trim((string) ($coreListRowsMode ?? 'legacy_rows'));
$coreListFeedbackHtml = trim((string) ($coreListFeedbackHtml ?? ''));
$coreListModeNavHtml = trim((string) ($coreListModeNavHtml ?? ''));
$coreListUtilityActionsHtml = trim((string) ($coreListUtilityActionsHtml ?? ''));
$coreListTableClass = trim((string) ($coreListTableClass ?? 'w-full text-left border-collapse'));
$coreListTableBodyClass = trim((string) ($coreListTableBodyClass ?? 'divide-y divide-secondary/10'));
$coreListTableBodyAttributes = isset($coreListTableBodyAttributes) && is_array($coreListTableBodyAttributes)
    ? $coreListTableBodyAttributes
    : [];
$coreListSurfaceExtraAttributes = isset($coreListSurfaceExtraAttributes) && is_array($coreListSurfaceExtraAttributes)
    ? $coreListSurfaceExtraAttributes
    : [];
if ($coreListDefinition->filters !== [] && $coreListFilterControlsHtml === '') {
    throw new InvalidArgumentException('Los filtros declarados requieren sus controles internos.');
}
if ($coreListDefinition->filters === [] && $coreListFilterControlsHtml !== '') {
    throw new InvalidArgumentException('No se pueden renderizar controles de filtros no declarados.');
}
if (preg_match('/<\s*form\b/i', $coreListFilterControlsHtml) === 1) {
    throw new InvalidArgumentException('El dominio no puede anidar formularios dentro de CoreList.');
}
if (preg_match('/<\s*form\b/i', $coreListUtilityActionsHtml) === 1) {
    throw new InvalidArgumentException('Las utilidades de CoreList deben delegar sus mutaciones al dominio, no anidar formularios.');
}
if ($coreListRowsHtml !== '' && preg_match('/<\s*(?:table|thead|tbody)\b/i', $coreListRowsHtml) === 1) {
    throw new InvalidArgumentException('El dominio puede entregar filas, pero no el armazón de tabla CoreList.');
}
if (!in_array($coreListRowsMode, ['legacy_rows', 'columns'], true)) {
    throw new InvalidArgumentException('El modo de filas CoreList no es válido.');
}
if ($coreListRowsMode === 'columns' && $coreListRowsHtml !== '') {
    throw new InvalidArgumentException('El modo columns no admite filas HTML del dominio.');
}

$definition = $coreListDefinition;
$state = $coreListState;
$result = $coreListResult;
$surface = $definition->surface;
$navigation = $definition->navigation;
$urlBuilder = new CoreListUrlBuilder($definition, $state);
$renderPartial = static function (string $name, array $variables): string {
    extract($variables, EXTR_SKIP);
    ob_start();
    include __DIR__ . '/' . $name . '.php';
    return (string) ob_get_clean();
};
$renderHidden = static function (array $parameters): string {
    $html = '';
    foreach ($parameters as $name => $value) {
        $values = is_array($value) ? $value : [$value];
        foreach ($values as $item) {
            $fieldName = is_array($value) ? $name . '[]' : $name;
            $html .= '<input type="hidden" name="' . CoreListRenderer::escape((string) $fieldName) . '" value="' . CoreListRenderer::escape((string) $item) . '">';
        }
    }
    return $html;
};
$formParameters = static function (array $stateParameters) use ($urlBuilder): array {
    return array_replace($urlBuilder->baseParameters(), $stateParameters);
};
$hxAttributes = static function (string $endpoint) use ($navigation): string {
    return ' hx-get="' . CoreListRenderer::escape($endpoint) . '"'
        . ' hx-target="' . CoreListRenderer::escape($navigation->target) . '"'
        . ' hx-swap="' . CoreListRenderer::escape($navigation->swap) . '"'
        . ' hx-push-url="false" data-core-list-navigation-form="1"';
};

$toolbarLeadingHtml = '';
if ($definition->search->enabled) {
    $searchExcluded = [$definition->search->parameter];
    if ($definition->pagination->enabled) {
        $searchExcluded[] = $definition->pagination->pageParameter;
        $searchExcluded[] = $definition->pagination->cursorParameter;
        $searchExcluded[] = $definition->pagination->cursorDirectionParameter;
    }
    $toolbarLeadingHtml = '<form method="get" action="' . CoreListRenderer::escape($urlBuilder->formAction()) . '" data-core-list-search-form="1"'
        . $hxAttributes($urlBuilder->endpoint([], true)) . ' class="w-full min-w-[240px] max-w-full sm:w-[420px]">'
        . $renderHidden($formParameters($urlBuilder->stateParameters($searchExcluded)))
        . '<label class="sr-only" for="' . CoreListRenderer::escape($definition->id . '-search') . '">Buscar</label>'
        . '<input id="' . CoreListRenderer::escape($definition->id . '-search') . '" type="search" name="' . CoreListRenderer::escape($definition->search->parameter) . '" value="' . CoreListRenderer::escape($state->search) . '" placeholder="' . CoreListRenderer::escape($definition->search->placeholder) . '" data-core-list-search="' . CoreListRenderer::escape($definition->search->strategy) . '" data-core-list-search-fields="' . CoreListRenderer::escape(implode(',', $definition->search->fields)) . '" data-core-list-search-debounce="' . $definition->search->debounceMs . '" class="' . ui_field_classes('text') . '">'
        . '</form>';
}

$toolbarControlsHtml = $coreListUtilityActionsHtml;
if ($definition->filters !== []) {
    $filterExcluded = array_map(static fn($filter): string => $filter->id, $definition->filters);
    if ($definition->pagination->enabled) {
        $filterExcluded[] = $definition->pagination->pageParameter;
        $filterExcluded[] = $definition->pagination->cursorParameter;
        $filterExcluded[] = $definition->pagination->cursorDirectionParameter;
    }
    $clearOverrides = [];
    foreach ($definition->filters as $filter) {
        $clearOverrides[$filter->id] = null;
    }
    $filterForm = '<form method="get" action="' . CoreListRenderer::escape($urlBuilder->formAction()) . '" data-core-list-filter-form="1" data-core-list-filter-debounce="350"'
        . $hxAttributes($urlBuilder->endpoint([], true)) . ' class="space-y-3">'
        . $renderHidden($formParameters($urlBuilder->stateParameters($filterExcluded)))
        . $coreListFilterControlsHtml
        . '<div class="flex items-center justify-end pt-2">'
        . '<a data-core-list-filter-clear="1" href="' . CoreListRenderer::escape($urlBuilder->pushUrl($clearOverrides)) . '" hx-get="' . CoreListRenderer::escape($urlBuilder->endpoint($clearOverrides)) . '" hx-target="' . CoreListRenderer::escape($navigation->target) . '" hx-swap="' . CoreListRenderer::escape($navigation->swap) . '" hx-push-url="' . CoreListRenderer::escape($urlBuilder->pushUrl($clearOverrides)) . '" class="' . ui_button_classes('secondary', 'md') . '">Limpiar</a>'
        . '</div></form>';
    /*
     * SALIDA DE ESCAPE DECLARADA, y es la unica de las siete vistas.
     *
     * El contenido de este popover no es un conjunto de opciones que este
     * compositor pueda declarar: es un `<form>` que transporta TODO el estado
     * de la lista en campos ocultos (`$renderHidden($formParameters(...))`) y
     * cierra con su propio "Limpiar". Los controles de dentro los entrega cada
     * dominio en `$coreListFilterControlsHtml` -doce vistas del core mas los
     * modulos externos- a partir de `ListDefinition->filters`, que YA es un
     * contrato declarativo propio (`src/UI/List/ListFilter.php`: id, label,
     * control, options, multiple).
     *
     * Migrar esto al vocabulario no seria unificar un popover: seria cambiar
     * el contrato publico de CoreList y las doce vistas que lo alimentan. Es
     * un lote aparte, y el camino esta a la vista: `ListFilter` ya tiene el
     * `control` y las `options` que el vocabulario necesita.
     */
    $toolbarControlsHtml .= $renderPartial('core_table_filters_popover', [
        'tableFiltersWrapId' => $definition->id . '-filters-wrap',
        'tableFiltersButtonId' => $definition->id . '-filters-button',
        'tableFiltersPopoverId' => $definition->id . '-filters-panel',
        'tableFiltersPopoverContentHtml' => $filterForm,
        'tableFiltersPopoverWidthClass' => count($definition->filters) <= 2
            ? 'w-[360px]'
            : (count($definition->filters) <= 4 ? 'w-[560px]' : 'w-[760px]'),
        'tableFiltersCoreListPanel' => 'filters',
        'tableFiltersButtonAttributes' => ['data-core-list-control' => 'filters'],
    ]);
}

if ($definition->sort->enabled) {
    $sortExcluded = [$definition->sort->parameter];
    if ($definition->pagination->enabled) {
        $sortExcluded[] = $definition->pagination->pageParameter;
        $sortExcluded[] = $definition->pagination->cursorParameter;
        $sortExcluded[] = $definition->pagination->cursorDirectionParameter;
    }
    $optionsHtml = '';
    foreach ($definition->sort->options as $value => $label) {
        $optionsHtml .= '<option value="' . CoreListRenderer::escape($value) . '"' . ($state->sort === $value ? ' selected' : '') . '>Orden: ' . CoreListRenderer::escape($label) . '</option>';
    }
    $toolbarControlsHtml .= '<form method="get" action="' . CoreListRenderer::escape($urlBuilder->formAction()) . '" data-core-list-control="sort"'
        . $hxAttributes($urlBuilder->endpoint([], true)) . '>'
        . $renderHidden($formParameters($urlBuilder->stateParameters($sortExcluded)))
        . '<label class="sr-only" for="' . CoreListRenderer::escape($definition->id . '-sort') . '">Orden</label>'
        . '<select id="' . CoreListRenderer::escape($definition->id . '-sort') . '" name="' . CoreListRenderer::escape($definition->sort->parameter) . '" onchange="this.form.requestSubmit()" class="' . ui_field_classes('select', 'md', 'auto') . '">' . $optionsHtml . '</select>'
        . '</form>';
}

$columnsContentHtml = '<div class="grid gap-3 sm:grid-cols-2">';
foreach ($definition->columns() as $column) {
    if (!$column->configurable) {
        continue;
    }
    $columnsContentHtml .= '<label class="inline-flex min-w-0 items-center gap-2 text-sm text-primary"><input type="checkbox" class="' . ui_field_classes('choice') . '" data-core-list-column-toggle="' . CoreListRenderer::escape($column->id) . '"' . ($column->visibleByDefault ? ' checked' : '') . '> <span class="truncate">' . CoreListRenderer::escape($column->label) . '</span></label>';
}
$columnsContentHtml .= '</div>';
$toolbarControlsHtml .= $renderPartial('core_table_columns_popover', [
    'tableColumnsWrapId' => $definition->id . '-columns-wrap',
    'tableColumnsButtonId' => $definition->id . '-columns-button',
    'tableColumnsPopoverId' => $definition->id . '-columns-panel',
    'tableColumnsPopoverContentHtml' => $columnsContentHtml,
    'tableColumnsPopoverWidthClass' => count($definition->columns()) <= 6 ? 'w-[360px]' : 'w-[480px]',
    'tableColumnsButtonAttributes' => ['data-core-list-control' => 'columns'],
    'tableColumnsPopoverAttributes' => $surface->panelAttributes('columns'),
]);
$toolbarControlsHtml .= '<button type="button" data-core-list-control="reset" data-core-list-reset data-core-list-reset-url="' . CoreListRenderer::escape($urlBuilder->endpoint([], true)) . '" data-core-list-reset-push-url="' . CoreListRenderer::escape($urlBuilder->pushUrl([], true)) . '" class="' . ui_button_classes('secondary', 'md') . '">Restablecer</button>';

$toolbarHtml = $renderPartial('core_table_toolbar', [
    'tableToolbarId' => $definition->id . '-toolbar',
    'tableToolbarLeadingHtml' => $toolbarLeadingHtml,
    'tableToolbarContentHtml' => $toolbarControlsHtml,
    'tableToolbarAttributes' => ['data-core-list-toolbar' => $definition->id],
]);

$renderer = new CoreListRenderer();
$buildTableColumns = static function () use ($definition, $state, $urlBuilder): array {
    return array_map(static function ($column) use ($definition, $state, $urlBuilder): array {
        $attributes = [];
        if ($definition->sort->enabled && $column->isSortable()) {
            $attributes['data-core-list-sort-column'] = $column->id;
            $sortOverrides = [$definition->sort->parameter => null];
            if ($definition->pagination->enabled) {
                if ($definition->pagination->strategy === 'page') {
                    $sortOverrides[$definition->pagination->pageParameter] = 1;
                } else {
                    $sortOverrides[$definition->pagination->cursorParameter] = null;
                    $sortOverrides[$definition->pagination->cursorDirectionParameter] = null;
                }
            }
            foreach ($column->sortValues as $direction => $sortValue) {
                $sortOverrides[$definition->sort->parameter] = $sortValue;
                $attributes['data-core-list-sort-' . $direction . '-value'] = $sortValue;
                $attributes['data-core-list-sort-' . $direction . '-url'] = $urlBuilder->endpoint($sortOverrides);
                $attributes['data-core-list-sort-' . $direction . '-push-url'] = $urlBuilder->pushUrl($sortOverrides);
            }
            $attributes['data-core-list-sort-current'] = $state->sort;
        }
        return [
            'id' => $column->id,
            'label' => $column->label,
            'align' => $column->align,
            'class' => trim('px-4 py-4 label-mono text-secondary ' . $column->headerClass),
            'attributes' => $attributes,
        ];
    }, $definition->columns());
};
if ($coreListRowsMode === 'legacy_rows' && $coreListRowsHtml !== '') {
    if ($definition->search->strategy === 'client' && $result->rows !== []) {
        $coreListRowsHtml .= '<tr data-core-list-client-empty hidden><td colspan="' . count($definition->columns()) . '" class="py-8 text-center text-secondary">' . CoreListRenderer::escape($result->emptyMessage) . '</td></tr>';
    }
    $tableColumns = $buildTableColumns();
    $tableId = $definition->id . '-table';
    $tableRowsHtml = $coreListRowsHtml;
    $tableEmptyMessage = $result->emptyMessage;
    $tableClass = $coreListTableClass;
    $tableBodyAttributes = array_merge($coreListTableBodyAttributes, ['class' => $coreListTableBodyClass]);
    $tableAttributes = [];
    $tableHtml = $renderPartial('core_table', compact('tableId', 'tableColumns', 'tableRowsHtml', 'tableEmptyMessage', 'tableClass', 'tableBodyAttributes', 'tableAttributes'));
} else {
    $tableColumns = $buildTableColumns();
    if ($definition->rowActions !== []) {
        // Las acciones pertenecen al contrato de CoreList y no son una columna
        // configurable: el renderer siempre emite su celda al usar columns.
        $tableColumns[] = [
            'id' => 'actions',
            'label' => 'Acciones',
            'align' => 'right',
            'class' => 'px-4 py-4 label-mono text-secondary whitespace-nowrap',
        ];
    }
    $tableId = $definition->id . '-table';
    $tableRowsHtml = $renderer->renderRows($definition, $result->rows, [], $result->emptyMessage, $definition->search->strategy === 'client');
    $tableEmptyMessage = $result->emptyMessage;
    $tableClass = $coreListTableClass;
    $tableBodyAttributes = array_merge($coreListTableBodyAttributes, ['class' => $coreListTableBodyClass]);
    $tableAttributes = ['data-core-list-presentation' => 'standard'];
    $tableHtml = $renderPartial('core_table', compact('tableId', 'tableColumns', 'tableRowsHtml', 'tableEmptyMessage', 'tableClass', 'tableBodyAttributes', 'tableAttributes'));
}

$footerSummary = 'Mostrando ' . count($result->rows) . ' de ' . $result->total;
$perPageControl = '';
$paginationNav = '';
if ($definition->pagination->enabled && $definition->pagination->strategy === 'page') {
    $start = $result->rows === [] ? 0 : (($state->page - 1) * $state->perPage) + 1;
    $end = $result->rows === [] ? 0 : min($result->total, $start + count($result->rows) - 1);
    $footerSummary = 'Mostrando ' . $start . '-' . $end . ' de ' . $result->total;

    $perPageExcluded = [$definition->pagination->perPageParameter, $definition->pagination->pageParameter];
    $perPageOptions = '';
    foreach ($definition->pagination->allowedPerPage as $size) {
        $perPageOptions .= '<option value="' . $size . '"' . ($state->perPage === $size ? ' selected' : '') . '>' . $size . '</option>';
    }
    $perPageControl = '<form method="get" action="' . CoreListRenderer::escape($urlBuilder->formAction()) . '"'
        . $hxAttributes($urlBuilder->endpoint([], true)) . '>'
        . $renderHidden($formParameters($urlBuilder->stateParameters($perPageExcluded)))
        . '<select name="' . CoreListRenderer::escape($definition->pagination->perPageParameter) . '" onchange="this.form.requestSubmit()" class="' . ui_field_classes('select', 'md', 'auto') . '">' . $perPageOptions . '</select>'
        . '</form>';

    if ($state->page > 1) {
        $previousPage = $state->page - 1;
        $paginationNav .= '<a data-core-list-page="previous" href="' . CoreListRenderer::escape($urlBuilder->pushUrl([$definition->pagination->pageParameter => $previousPage])) . '" hx-get="' . CoreListRenderer::escape($urlBuilder->endpoint([$definition->pagination->pageParameter => $previousPage])) . '" hx-target="' . CoreListRenderer::escape($navigation->target) . '" hx-swap="' . CoreListRenderer::escape($navigation->swap) . '" hx-push-url="' . CoreListRenderer::escape($urlBuilder->pushUrl([$definition->pagination->pageParameter => $previousPage])) . '" class="h-9 rounded-md border border-secondary/20 px-3 inline-flex items-center text-xs">Anterior</a>';
    }
    if (($state->page * $state->perPage) < $result->total) {
        $nextPage = $state->page + 1;
        $paginationNav .= '<a data-core-list-page="next" href="' . CoreListRenderer::escape($urlBuilder->pushUrl([$definition->pagination->pageParameter => $nextPage])) . '" hx-get="' . CoreListRenderer::escape($urlBuilder->endpoint([$definition->pagination->pageParameter => $nextPage])) . '" hx-target="' . CoreListRenderer::escape($navigation->target) . '" hx-swap="' . CoreListRenderer::escape($navigation->swap) . '" hx-push-url="' . CoreListRenderer::escape($urlBuilder->pushUrl([$definition->pagination->pageParameter => $nextPage])) . '" class="h-9 rounded-md border border-secondary/20 px-3 inline-flex items-center text-xs">Siguiente</a>';
    }
    $paginationNav .= '<span class="label-mono text-[10px] text-secondary">Página ' . $state->page . '</span>';
} elseif ($definition->pagination->enabled && $definition->pagination->strategy === 'cursor') {
    $footerSummary = 'Mostrando ' . count($result->rows) . ($result->hasMore ? '+' : '') . ' resultados';
    $cursorExcluded = [$definition->pagination->perPageParameter, $definition->pagination->cursorParameter, $definition->pagination->cursorDirectionParameter];
    $perPageOptions = '';
    foreach ($definition->pagination->allowedPerPage as $size) {
        $perPageOptions .= '<option value="' . $size . '"' . ($state->perPage === $size ? ' selected' : '') . '>' . $size . '</option>';
    }
    $perPageControl = '<form method="get" action="' . CoreListRenderer::escape($urlBuilder->formAction()) . '"'
        . $hxAttributes($urlBuilder->endpoint([], true)) . '>'
        . $renderHidden($formParameters($urlBuilder->stateParameters($cursorExcluded)))
        . '<select name="' . CoreListRenderer::escape($definition->pagination->perPageParameter) . '" onchange="this.form.requestSubmit()" class="' . ui_field_classes('select', 'md', 'auto') . '">' . $perPageOptions . '</select>'
        . '</form>';
    if ($result->previousCursor !== '') {
        $previousCursorState = [$definition->pagination->cursorParameter => $result->previousCursor, $definition->pagination->cursorDirectionParameter => 'prev'];
        $paginationNav .= '<a data-core-list-page="previous" href="' . CoreListRenderer::escape($urlBuilder->pushUrl($previousCursorState)) . '" hx-get="' . CoreListRenderer::escape($urlBuilder->endpoint($previousCursorState)) . '" hx-target="' . CoreListRenderer::escape($navigation->target) . '" hx-swap="' . CoreListRenderer::escape($navigation->swap) . '" hx-push-url="' . CoreListRenderer::escape($urlBuilder->pushUrl($previousCursorState)) . '" class="h-9 rounded-md border border-secondary/20 px-3 inline-flex items-center text-xs">Anterior</a>';
    }
    if ($result->nextCursor !== '') {
        $nextCursorState = [$definition->pagination->cursorParameter => $result->nextCursor, $definition->pagination->cursorDirectionParameter => 'next'];
        $paginationNav .= '<a data-core-list-page="next" href="' . CoreListRenderer::escape($urlBuilder->pushUrl($nextCursorState)) . '" hx-get="' . CoreListRenderer::escape($urlBuilder->endpoint($nextCursorState)) . '" hx-target="' . CoreListRenderer::escape($navigation->target) . '" hx-swap="' . CoreListRenderer::escape($navigation->swap) . '" hx-push-url="' . CoreListRenderer::escape($urlBuilder->pushUrl($nextCursorState)) . '" class="h-9 rounded-md border border-secondary/20 px-3 inline-flex items-center text-xs">Siguiente</a>';
    }
}

$footerHtml = $renderPartial('core_table_footer', [
    'tableFooterId' => $definition->id . '-footer',
    'tableFooterSummary' => $footerSummary,
    'tableFooterPerPageControl' => $perPageControl,
    'tableFooterNav' => $paginationNav,
    'tableFooterSummaryAttributes' => ['aria-live' => 'polite'],
]);

$surfaceAttributes = array_merge($surface->rootAttributes(), $coreListSurfaceExtraAttributes, [
    'data-core-list-endpoint' => $navigation->endpoint,
    'data-core-list-push-url' => $navigation->pushUrl,
    'data-core-list-target' => $navigation->target,
    'data-core-list-swap' => $navigation->swap,
]);
if ($definition->sort->enabled) {
    $surfaceAttributes['data-core-list-sort-preferences'] = $surface->resolvedPreferencesKey() . ':sort';
    $surfaceAttributes['data-core-list-sort-parameter'] = $definition->sort->parameter;
}
$coreListSurfaceId = $definition->id . '-surface';
$coreListSurfaceAttributes = $surfaceAttributes;
$coreListSurfaceModeNavHtml = $coreListModeNavHtml;
$coreListSurfaceToolbarHtml = $toolbarHtml;
$coreListSurfaceFiltersHtml = '';
$coreListSurfaceColumnsHtml = '';
$coreListSurfaceFeedbackHtml = $coreListFeedbackHtml;
$coreListSurfaceDataHtml = $tableHtml;
$coreListSurfaceFooterHtml = $footerHtml;
$coreListSurfaceDataMode = 'table';
include __DIR__ . '/core_list_surface.php';
