<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$view = (string) file_get_contents($root . '/views/notas.php');
$css = (string) file_get_contents($root . '/assets/css/core-pines.css');
$failures = 0;

$assert = static function (bool $condition, string $message) use (&$failures): void {
    if ($condition) {
        echo "[PASS] {$message}\n";
        return;
    }
    $failures++;
    echo "[FAIL] {$message}\n";
};

$start = strpos($view, '<div id="note-preview-modal"');
$end = $start === false ? false : strpos($view, "<?php include __DIR__ . '/partials/media_picker_modal.php'; ?>", $start);
$modal = $start !== false && $end !== false ? substr($view, $start, $end - $start) : '';

$assert(
    str_contains($modal, 'data-core-pines-modal-root="1"')
        && str_contains($modal, 'data-core-pines-modal-variant="settings"')
        && str_contains($modal, 'data-core-pines-modal-size="wide"')
        && str_contains($modal, 'hidden aria-hidden="true"')
        && str_contains($modal, 'class="core-pines-modal core-pines-modal--settings core-pines-modal--wide"'),
    'La vista previa de Nota adopta la superficie flotante settings/wide de CorePines.'
);

$assert(
    str_contains($modal, 'data-core-pines-modal-backdrop="1"')
        && str_contains($modal, 'class="core-pines-modal__backdrop"')
        && str_contains($modal, 'class="core-pines-modal__viewport"')
        && str_contains($modal, 'data-core-pines-modal-dialog="1"')
        && str_contains($css, 'backdrop-filter: blur(3px);'),
    'Backdrop, viewport y diálogo usan el contrato que deja visible y desenfocado el fondo del CRM.'
);

$assert(
    str_contains($modal, 'class="core-pines-modal__header"')
        && str_contains($modal, 'class="core-pines-modal__eyebrow"')
        && str_contains($modal, 'id="note-preview-title" class="core-pines-modal__title')
        && str_contains($modal, 'data-core-pines-modal-close="1"')
        && str_contains($modal, 'aria-label="Cerrar vista previa de nota"')
        && str_contains($modal, 'class="core-pines-modal__body'),
    'La cabecera, cierre accesible y cuerpo siguen la composición del modal canónico.'
);

$assert(
    str_contains($modal, 'id="note-preview-content"')
        && str_contains($modal, 'id="note-preview-media"')
        && str_contains($modal, 'id="note-thread-list"')
        && str_contains($modal, 'id="note-thread-form"')
        && str_contains($modal, 'id="note-preview-open-edit"'),
    'Contenido, adjuntos, chat y salto a edición permanecen dentro de la vista previa.'
);

$assert(
    str_contains($view, "window.CorePines.openModal('note-preview-modal', { initialFocus: '#note-preview-close' });")
        && str_contains($view, "window.CorePines.closeModal('note-preview-modal');")
        && !str_contains($view, "previewModal?.classList.remove('hidden')")
        && !str_contains($view, "document.getElementById('note-preview-backdrop')?.addEventListener")
        && !str_contains($view, 'previewModalRoot.parentElement !== document.body'),
    'Apertura, cierre, foco, backdrop y portal quedan delegados en CorePines sin ciclo vanilla duplicado.'
);

$assert(
    str_contains($view, "return node instanceof HTMLElement && !node.hidden && !node.classList.contains('hidden');"),
    'La compatibilidad con overlays legacy distingue correctamente un Modal CorePines cerrado mediante hidden.'
);

echo "\nFailures: {$failures}\n";
exit($failures === 0 ? 0 : 1);
