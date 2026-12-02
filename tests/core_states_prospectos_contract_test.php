<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$partial = (string) file_get_contents($root . '/views/partials/core_state.php');
$view = (string) file_get_contents($root . '/views/prospectos.php');
$theme = (string) file_get_contents($root . '/assets/css/theme-runtime-v2.css');

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$renderState = static function (array $coreState) use ($root): string {
    ob_start();
    include $root . '/views/partials/core_state.php';
    return (string) ob_get_clean();
};

$renderedError = $renderState([
    'kind' => 'error',
    'tone' => 'danger',
    'message' => 'No se pudo cargar el listado de prospectos. Inténtalo de nuevo.',
    'region' => 'table',
    'attributes' => [
        'class' => 'domain-override',
        'role' => 'note',
        'data-prospects-list-error' => '1',
    ],
]);

$assert(
    str_contains($partial, 'data-core-state')
        && str_contains($partial, 'data-core-state-kind')
        && str_contains($partial, 'data-core-state-region')
        && str_contains($partial, "data-ds-component' => 'state'")
        && str_contains($partial, "data-ds-accent' => \$tone"),
    'CoreStates declara un contrato de render identificable y temable.'
);
$assert(
    str_contains($partial, "\$defaultRole = \$kind === 'error' ? 'alert' : 'status'")
        && str_contains($partial, "\$kind === 'error' ? 'assertive' : 'polite'")
        && str_contains($partial, 'core-state__message')
        && str_contains($partial, 'core-state__description'),
    'CoreStates centraliza roles ARIA, aria-live y estructura de mensaje.'
);
$assert(
    str_contains($renderedError, 'data-core-state="1"')
        && str_contains($renderedError, 'data-core-state-kind="error"')
        && str_contains($renderedError, 'data-core-state-region="table"')
        && str_contains($renderedError, 'data-ds-accent="danger"')
        && str_contains($renderedError, 'role="alert"')
        && str_contains($renderedError, 'aria-live="assertive"')
        && str_contains($renderedError, 'data-prospects-list-error="1"')
        && str_contains($renderedError, 'No se pudo cargar el listado de prospectos. Inténtalo de nuevo.')
        && !str_contains($renderedError, 'domain-override')
        && !str_contains($renderedError, 'role="note"'),
    'CoreStates renderiza error accesible y protege atributos reservados del contrato.'
);
$assert(
    str_contains($view, "include __DIR__ . '/partials/core_state.php';")
        && str_contains($view, "'kind' => 'error'")
        && str_contains($view, "'tone' => 'danger'")
        && str_contains($view, "'data-prospects-list-error' => '1'")
        && str_contains($view, '$prospectsListError'),
    'Prospectos delega el error operativo al partial sin exponer detalle PDO.'
);
$assert(
    str_contains($view, '$prospectsHasActiveFilters = $search !==')
        && str_contains($view, "'kind' => \$prospectsHasActiveFilters ? 'no_results' : 'empty'")
        && str_contains($view, 'No se encontraron prospectos con los filtros actuales.')
        && str_contains($view, 'Sin prospectos registrados.'),
    'Prospectos conserva la diferencia entre no_results filtrado y empty inicial.'
);
$assert(
    str_contains($view, 'id="prospects-grid-empty-by-columns"')
        && str_contains($view, "'kind' => 'no_results'")
        && str_contains($view, 'No hay registros visibles con los filtros de columnas.')
        && str_contains($view, "'region' => 'inline'"),
    'Prospectos conserva el estado cliente de columnas ocultas como no_results inline.'
);
$assert(
    str_contains($theme, '[data-ds-component="state"][data-core-state]')
        && str_contains($theme, '[data-core-state-region="table"]')
        && str_contains($theme, '[data-core-state-region="inline"]')
        && str_contains($theme, '.core-state--compact'),
    'Theme V2 gobierna la presentación mínima de CoreStates.'
);

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
