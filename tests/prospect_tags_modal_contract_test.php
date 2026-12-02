<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$view = (string) file_get_contents($root . '/views/prospectos.php');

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

$modal = $between($view, '<div id="prospects-tags-modal"', '<?php ob_start(); ?>');
$modalFlow = $between($view, 'const openProspectTagsModal = () =>', "tagsCreateForm?.addEventListener('submit'");
$tagsRenderer = $between($view, 'const renderProspectTagsModalList = () =>', 'const openProspectTagsModal = () =>');
$triggerMatches = [];
preg_match('/<button\\b[^>]*data-prospects-tags-open[^>]*>.*?<\\/button>/s', $view, $triggerMatches);
$trigger = (string) ($triggerMatches[0] ?? '');

$assert(
    str_contains($view, "postProspectAction('create_label'")
        && str_contains($view, "postProspectAction('update_label'")
        && str_contains($view, "postProspectAction('delete_label'")
        && str_contains($view, 'reloadList();'),
    'El modal conserva los flujos CRUD y la recarga de etiquetas existentes.'
);
$assert(
    $tagsRenderer !== ''
        && !str_contains($tagsRenderer, 'row.innerHTML')
        && str_contains($tagsRenderer, 'tagsList.replaceChildren()')
        && str_contains($tagsRenderer, 'nameInput.value = String(tag.name || \'\')')
        && str_contains($tagsRenderer, "nameInput.setAttribute('aria-label', 'Nombre de etiqueta');")
        && str_contains($tagsRenderer, "colorInput.setAttribute('aria-label', 'Color de etiqueta');")
        && str_contains($tagsRenderer, "row.className = 'flex min-w-0 items-center gap-2';")
        && str_contains($tagsRenderer, "nameInput.className = 'min-w-0 bg-neutral px-3 h-9 rounded-md border border-secondary/20 text-sm focus-visible:ring-2 focus-visible:ring-tertiary/40 flex-1';")
        && str_contains($tagsRenderer, "colorInput.className = 'bg-neutral px-2 h-9 rounded-md border border-secondary/20 focus-visible:ring-2 focus-visible:ring-tertiary/40 w-16';")
        && str_contains($tagsRenderer, "saveButton.className = 'px-2 h-9 rounded-md border text-xs focus-visible:ring-2 focus-visible:ring-tertiary/40';")
        && str_contains($tagsRenderer, "deleteButton.className = 'px-2 h-9 rounded-md border border-red-500/30 text-red-600 text-xs focus-visible:ring-2 focus-visible:ring-red-500/40';"),
    'El editor conserva los sinks DOM seguros incorporados en MNT-010.'
);
$assert(
    $modal !== ''
        && str_contains($modal, 'data-core-pines-modal-root="1"')
        && str_contains($modal, 'data-core-pines-modal-variant="settings"')
        && str_contains($modal, 'data-core-pines-modal-size="wide"')
        && str_contains($modal, 'hidden')
        && str_contains($modal, 'aria-hidden="true"')
        && str_contains($modal, 'core-pines-modal core-pines-modal--settings core-pines-modal--wide'),
    'La raíz de etiquetas adopta Modal CorePines settings de ancho adecuado.'
);
$assert(
    $modal !== ''
        && str_contains($modal, 'data-core-pines-modal-backdrop="1"')
        && str_contains($modal, 'core-pines-modal__viewport')
        && str_contains($modal, 'role="dialog"')
        && str_contains($modal, 'aria-modal="true"')
        && str_contains($modal, 'aria-labelledby="prospects-tags-modal-title"')
        && str_contains($modal, 'tabindex="-1"')
        && str_contains($modal, 'data-core-pines-modal-dialog="1"'),
    'El diálogo, viewport y backdrop usan el contrato accesible de CorePines.'
);
$assert(
    $modal !== ''
        && str_contains($modal, 'core-pines-modal__header')
        && str_contains($modal, 'id="prospects-tags-modal-title"')
        && str_contains($modal, 'core-pines-modal__description')
        && str_contains($modal, 'data-core-pines-modal-close="1"')
        && str_contains($modal, 'aria-label="Cerrar gestión de etiquetas"')
        && str_contains($modal, 'focus-visible:ring-2 focus-visible:ring-tertiary/40'),
    'El encabezado settings declara título, descripción y cierre contractual etiquetado.'
);
$assert(
    $modal !== ''
        && str_contains($modal, '<label for="prospects-tags-create-name">Nombre</label>')
        && str_contains($modal, 'id="prospects-tags-create-name"')
        && str_contains($modal, '<label for="prospects-tags-create-color">Color</label>')
        && str_contains($modal, 'id="prospects-tags-create-color"')
        && str_contains($modal, 'core-pines-modal__form')
        && str_contains($modal, 'core-pines-modal__footer')
        // El foco visible ya no se escribe en el marcado: vive en la primitiva,
        // que es también quien resuelve la piel de esta acción.
        && str_contains($modal, 'core-pines-modal__primary-action <?php echo ui_button_classes(')
        && str_contains($modal, 'overflow-y-auto')
        && str_contains($modal, 'overscroll-contain')
        && str_contains($modal, 'min-w-0'),
    'El alta tiene controles etiquetados y el contenido/lista admite nombres largos con scroll.'
);
$assert(
    $modal !== '' && !str_contains($modal, 'placeholder='),
    'El campo con etiqueta visible no duplica una instrucción mediante placeholder.'
);
$assert(
    $trigger !== ''
        && str_contains($trigger, 'aria-label="Gestionar etiquetas de prospectos"')
        && str_contains($trigger, 'type="button"'),
    'El trigger icon-only de etiquetas tiene nombre accesible.'
);
$assert(
    $modalFlow !== ''
        && str_contains($modalFlow, "window.CorePines.openModal('prospects-tags-modal', { initialFocus: '#prospects-tags-create-name' });")
        && str_contains($modalFlow, 'if (shouldOpenTagsOnLoad && tagsModal)')
        && str_contains($modalFlow, 'openProspectTagsModal();')
        && str_contains($modalFlow, 'open_tags=1'),
    'La apertura usa CorePines con foco inicial y conserva open_tags/shouldOpenTagsOnLoad.'
);
$assert(
    $modalFlow !== ''
        && !str_contains($modalFlow, 'closeProspectTagsModal')
        && !str_contains($modalFlow, 'tagsModal.classList.add')
        && !str_contains($modalFlow, 'tagsModal.classList.remove')
        && !str_contains($modalFlow, 'tagsModal?.addEventListener'),
    'El flujo elimina cierre, clases y backdrop locales específicos del modal de etiquetas.'
);

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
