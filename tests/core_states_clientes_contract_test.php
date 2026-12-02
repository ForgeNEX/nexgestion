<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$view = (string) file_get_contents($root . '/views/partials/clientes/lista.php');
$partial = (string) file_get_contents($root . '/views/partials/core_state.php');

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

$tbody = $between($view, '<tbody id="clients-grid-body"', '</tbody>');
$emptyByColumns = $between($view, '<div id="clients-grid-empty-by-columns"', '</div>');

$assert(
    str_contains($view, 'data-core-list="clientes"')
        && str_contains($view, 'data-core-list-contract="v1"')
        && str_contains($view, 'router.php?view=clientes&modo=lista')
        && str_contains($view, 'clients-count-summary'),
    'Clientes conserva el contrato CoreList v1, rutas principales y conteo.'
);
$assert(
    $tbody !== ''
        && str_contains($tbody, '<?php if (empty($clients)): ?>')
        && str_contains($tbody, '$clientsHasActiveFilters = $search !==')
        && str_contains($tbody, "\$client_type_filter !== 'all'")
        && str_contains($tbody, '$client_has_phone')
        && str_contains($tbody, '$client_has_email')
        && str_contains($tbody, '$client_has_province')
        && str_contains($tbody, "\$client_created_from !== ''")
        && str_contains($tbody, "\$client_created_to !== ''")
        && str_contains($tbody, '$tag_filter_id > 0')
        && str_contains($tbody, "\$insight_filter !== 'all'"),
    'Clientes caracteriza filtros activos antes de elegir empty o no_results.'
);
$assert(
    $tbody !== ''
        && str_contains($tbody, "'kind' => \$clientsHasActiveFilters ? 'no_results' : 'empty'")
        && str_contains($tbody, 'No se encontraron clientes con los filtros actuales.')
        && str_contains($tbody, 'No se detectan nodos de clientes activos')
        && str_contains($tbody, "include __DIR__ . '/../core_state.php';"),
    'Clientes delega empty/no_results de tabla al partial CoreStates.'
);
$assert(
    $emptyByColumns !== ''
        && str_contains($emptyByColumns, "'kind' => 'no_results'")
        && str_contains($emptyByColumns, 'No hay registros visibles con los filtros de columnas.')
        && str_contains($emptyByColumns, "'region' => 'inline'")
        && str_contains($emptyByColumns, "'class' => 'core-state--compact'")
        && str_contains($emptyByColumns, "include __DIR__ . '/../core_state.php';"),
    'Clientes conserva el estado cliente de columnas ocultas como no_results inline.'
);
$assert(
    str_contains($partial, "if (!in_array(\$kind, ['empty', 'no_results', 'error'], true))")
        && str_contains($partial, "\$defaultRole = \$kind === 'error' ? 'alert' : 'status'")
        && str_contains($partial, 'data-ds-component')
        && str_contains($partial, 'data-ds-accent-role="icon"'),
    'El partial CoreStates mantiene la frontera mínima probada para empty/no_results/error.'
);
$assert(
    !str_contains($tbody, 'w-12 h-12 bg-neutral rounded-md flex items-center justify-center')
        && !str_contains($emptyByColumns, '<p class="label-mono text-[10px] text-secondary">'),
    'El markup visual local de estados se elimina del listado de Clientes.'
);

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
