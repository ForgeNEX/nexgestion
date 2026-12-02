<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$view = (string) file_get_contents($root . '/views/partials/gestion_gastos.php');
$router = (string) file_get_contents($root . '/router.php');

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$assert(str_contains($view, "'composer'], true") && str_contains($view, 'data-core-decision-surface="composer"'), 'Gastos reconoce y declara su composer in-page.');
$assert(str_contains($view, 'mode=composer') && str_contains($view, 'Volver al listado'), 'El alta navega a una URL propia y ofrece retorno explícito al listado.');
$assert(str_contains($view, 'expense_id=<?php echo (int) $gastosRow[\'id\']; ?>') && str_contains($view, '$gastosComposerPayload'), 'Editar gasto abre la misma ruta in-page e hidrata sus líneas desde el servidor.');
$assert(!str_contains($view, 'expense-form-dialog') && !str_contains($view, 'openForm(') && !str_contains($view, 'data-expense-open-composer'), 'El editor modal duplicado y sus ciclos locales ya no permanecen publicados.');
$assert(str_contains($view, 'id="expense-composer-form"') && str_contains($view, 'action=save_expenses') && str_contains($view, 'name="lines_json"'), 'El composer conserva el contrato de guardado por líneas.');
$assert(str_contains($view, 'data-core-datepicker-append-to="#expense-composer-dialog"') && substr_count($view, 'data-core-select') >= 2, 'El composer compone CoreDatepicker y CoreSelect en la misma superficie.');
$assert(!str_contains($view, 'data-expense-close-composer') && !str_contains($view, 'if (composer) composer.close()'), 'Cancelar y cerrar no tratan la superficie in-page como un dialog nativo.');
$assert(str_contains($view, "row.querySelectorAll('input, select')") && str_contains($view, 'function appendComposerLine(selectedCategory)'), 'Enter se enlaza a cada campo de línea y reutiliza la inserción de línea.');
$assert(str_contains($view, 'event.key !== \'Enter\' || event.isComposing') && str_contains($view, 'event.preventDefault();'), 'Enter no envía el formulario mientras compone una línea nueva.');
$assert(str_contains($view, 'window.__crmExpensesOpenComposer = openComposer') && str_contains($view, 'window.__crmExpensesOpenComposer(composerInitialPayload)'), 'El composer se hidrata también después de un swap HTMX ya inicializado.');
$assert(str_contains($router, '$editingExpenseId = max(0, (int) ($_POST[\'id\'] ?? 0), (int) ($_POST[\'draft_expense_id\'] ?? 0));') && str_contains($router, "in_array(\$action, ['save_expense', 'save_expenses'], true)"), 'Editar por composer exige gastos.editar incluso cuando el identificador viaja en draft_expense_id.');

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
