<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$picker = (string) file_get_contents($root . '/views/partials/media_picker_modal.php');
$notes = (string) file_get_contents($root . '/views/notas.php');
$tasks = (string) file_get_contents($root . '/views/tareas.php');
$admin = (string) file_get_contents($root . '/admin.php');
$mediaContract = (string) file_get_contents($root . '/PROMPTS/dominios/MEDIA.md');

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$assert(
    str_contains($picker, 'id="core-media-picker-modal" data-core-pines-modal-root="1" hidden aria-hidden="true"')
        && str_contains($picker, 'data-core-pines-modal-dialog="1"')
        && str_contains($picker, 'data-core-pines-modal-backdrop="1"'),
    'El selector de Medios debe ser un Modal CorePines accesible.'
);
$assert(
    str_contains($picker, "window.CorePines.openModal(modal, { initialFocus: '#core-media-picker-close' })")
        && str_contains($picker, 'window.CorePines.closeModal(modal)'),
    'El selector de Medios debe delegar apertura y cierre en CorePines.'
);
$assert(
    str_contains($picker, "closest('[data-core-media-picker-open=\"1\"]')")
        && str_contains($picker, 'target.dataset.coreMediaEntityType')
        && str_contains($picker, 'target.dataset.coreMediaEntityId'),
    'El selector de Medios debe exponer un trigger declarativo seguro para acciones de tabla.'
);
$assert(
    !str_contains($picker, "modal.classList.remove('hidden')")
        && !str_contains($picker, "window.addEventListener('keydown', onEsc)")
        && !str_contains($picker, 'core-media-picker-backdrop'),
    'El selector de Medios no debe conservar layering, backdrop ni Escape legacy.'
);
$assert(
    str_contains($picker, "window.dispatchEvent(new CustomEvent('core:media-picker:closed'))")
        && str_contains($picker, "attributeFilter: ['hidden']"),
    'El cierre por CorePines debe conservar el evento de compatibilidad de Medios.'
);
$assert(
    str_contains($notes, "window.CorePines.closeModal(mediaPicker)")
        && !str_contains($notes, "document.getElementById('core-media-picker-modal')?.classList.add('hidden')"),
    'Notas debe cerrar Medios mediante el ciclo CorePines antes de abrir o cerrar su propio modal.'
);
$assert(
    str_contains($tasks, "node instanceof HTMLElement && !node.hidden && !node.classList.contains('hidden')"),
    'Tareas debe reconocer modales CorePines visibles sin dejar el body bloqueado tras cerrarlos.'
);
$assert(
    str_contains($admin, "node.matches('[data-core-pines-modal-root=\"1\"]')")
        && str_contains($admin, 'window.CorePines.closeModal(node)'),
    'El shell debe cerrar Medios por CorePines antes de un swap HTMX.'
);
$assert(
    str_contains($mediaContract, 'se portaliza a `document.body`'),
    'El contrato de Medios debe documentar la capa modal compartida.'
);

foreach ([
    'views/notas.php',
    'views/tareas.php',
    'views/prospectos.php',
    'views/partials/clientes/detalle.php',
    'views/partials/gestion_gastos.php',
] as $caller) {
    $source = (string) file_get_contents($root . '/' . $caller);
    $assert(
        str_contains($source, 'coreOpenMediaPicker') || str_contains($source, 'media_picker_modal.php'),
        sprintf('%s debe montar o invocar el entry point universal de Medios.', $caller)
    );
}

foreach ([
    'views/notas.php' => 'data-core-media-entity-type="note"',
    'views/partials/clientes/lista.php' => 'data-core-media-entity-type="client"',
    'views/prospectos.php' => 'data-core-media-entity-type="prospect"',
    'views/tareas.php' => 'data-task-media-open',
    'views/partials/gestion_gastos.php' => 'data-expense-open-files',
] as $view => $expectedEntryPoint) {
    $source = (string) file_get_contents($root . '/' . $view);
    $assert(str_contains($source, $expectedEntryPoint), sprintf('%s debe exponer un acceso directo a Medios por entidad.', $view));
}

$prospects = (string) file_get_contents($root . '/views/prospectos.php');
$assert(
    substr_count($prospects, "include __DIR__ . '/partials/media_picker_modal.php';") >= 2,
    'Prospectos debe montar el picker de Medios tanto en detalle como en listado.'
);

echo "media_picker_modal_contract_test: OK\n";
