<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$view = (string) file_get_contents($root . '/views/partials/gestion_gastos.php');
$css = (string) file_get_contents($root . '/assets/css/core-pines.css');

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$assert(str_contains($view, 'id="expense-categories-dialog" data-core-pines-modal-root="1"'), 'Categorías de Gastos usa la raíz modal contractual de CorePines.');
$assert(str_contains($view, 'aria-labelledby="expense-categories-title"') && str_contains($view, 'data-core-pines-modal-backdrop="1"'), 'Categorías conserva diálogo accesible, backdrop y cierre declarativo.');
$assert(str_contains($view, 'class="core-pines-modal__body"') && str_contains($view, 'class="core-pines-modal__footer"'), 'Categorías separa cuerpo y acciones para mantener un único scroll interno.');
$assert(!str_contains($view, 'id="expense-categories-dialog" class="') && !str_contains($view, 'categoriesDialog.showModal()') && !str_contains($view, 'categories.close()') && !str_contains($view, 'data-expense-close-categories'), 'Categorías no conserva el ciclo de vida del dialog nativo ni listeners de cierre duplicados.');
$assert(!str_contains($view, 'max-h-[48vh] space-y-2 overflow-y-auto'), 'El listado de categorías no crea un segundo contenedor desplazable.');
$assert(str_contains($view, "window.CorePines.openModal(categoriesDialog") && str_contains($view, 'data-core-pines-modal-close="1"'), 'La apertura y el cierre delegan en CorePines.');
$assert(str_contains($css, '.core-pines-modal__viewport') && str_contains($css, 'overflow: hidden'), 'La capa compartida bloquea el scroll exterior del modal.');

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
