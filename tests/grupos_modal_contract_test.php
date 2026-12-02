<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$view = (string) file_get_contents($root . '/views/grupos.php');

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$assert(str_contains($view, 'id="group-modal"') && str_contains($view, 'data-core-pines-modal-root="1"') && str_contains($view, 'aria-labelledby="group-modal-title"'), 'El modal de grupos declara el root y diálogo accesible de CorePines.');
$assert(str_contains($view, 'data-core-pines-modal-backdrop="1"') && substr_count($view, 'data-core-pines-modal-close="1"') >= 2, 'El cierre por backdrop, cancelar y cabecera usa el contrato Modal.');
$assert(str_contains($view, 'core-pines-modal--settings') && str_contains($view, 'core-pines-modal__field') && str_contains($view, 'core-pines-modal__footer'), 'El formulario de grupos adopta la composición visual settings.');
$assert(str_contains($view, "window.CorePines.openModal('group-modal'") && str_contains($view, "window.CorePines.closeModal('group-modal')") && str_contains($view, 'window.CorePines.mountModals(document)'), 'Apertura, cierre HTMX y montaje del modal delegan en CorePines.');
$assert(str_contains($view, 'action=create') && str_contains($view, 'action=update') && str_contains($view, 'name="permission_source_group_id"'), 'El flujo de creación/edición conserva endpoints y base de permisos.');
$assert(!str_contains($view, 'group-modal-backdrop') && !str_contains($view, "modal.classList.add('hidden')") && !str_contains($view, "modal.classList.remove('hidden')"), 'El modal no conserva la capa vanilla ni su ciclo de vida local.');

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
