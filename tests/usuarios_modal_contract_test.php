<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$view = (string) file_get_contents($root . '/views/usuarios.php');

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$assert(str_contains($view, 'id="user-modal"') && str_contains($view, 'data-core-pines-modal-root="1"') && str_contains($view, 'aria-labelledby="user-modal-title"'), 'El modal de usuario declara el root y diálogo accesible de CorePines.');
$assert(str_contains($view, 'data-core-pines-modal-backdrop="1"') && substr_count($view, 'data-core-pines-modal-close="1"') >= 2, 'El cierre por backdrop, cancelar y cabecera usa el contrato Modal.');
$assert(str_contains($view, 'core-pines-modal--settings core-pines-modal--wide') && str_contains($view, 'core-pines-modal__body grid-cols-1 md:grid-cols-2') && str_contains($view, 'core-pines-modal__footer'), 'El formulario largo adopta la composición visual settings/wide.');
$assert(str_contains($view, "window.CorePines.openModal('user-modal'") && str_contains($view, "window.CorePines.closeModal('user-modal')") && str_contains($view, 'window.CorePines.mountModals(document)'), 'Apertura, cierre HTMX y montaje del modal delegan en CorePines.');
$assert(str_contains($view, 'action=create') && str_contains($view, 'action=update') && str_contains($view, 'data-core-select') && str_contains($view, 'data-core-mask="dni_nie"'), 'El piloto conserva create/update, CoreSelect y validación DNI/NIE.');
$assert(!str_contains($view, 'user-modal-backdrop') && !str_contains($view, "modal.classList.add('hidden')") && !str_contains($view, "modal.classList.remove('hidden')"), 'El modal de edición no conserva la capa ni el ciclo de vida vanilla anterior.');

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
