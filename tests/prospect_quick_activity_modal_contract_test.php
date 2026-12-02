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

$quickModal = $between($view, '<div id="prospect-quick-activity-modal"', '<div id="prospect-routes-modal"');
$quickFlow = $between($view, 'const quickModal = document.getElementById(\'prospect-quick-activity-modal\');', 'const routesModal = document.getElementById(\'prospect-routes-modal\');');
$routesModal = $between($view, '<div id="prospect-routes-modal"', '<script>');
$quickTriggerMatches = [];
preg_match('/<button\\b[^>]*data-quick-activity-open="1"[^>]*>.*?<\\/button>/s', $view, $quickTriggerMatches);
$quickTrigger = (string) ($quickTriggerMatches[0] ?? '');

$assert(
    $quickModal !== ''
        && str_contains($quickModal, 'hx-post="router.php?view=prospectos&modo=seguimiento&action=add_interaction"')
        && str_contains($quickModal, 'hx-target="#main-content"')
        && str_contains($quickModal, 'hx-swap="innerHTML"')
        && str_contains($quickModal, 'id="quick-activity-prospect-id" name="prospect_id"'),
    'La actividad rápida conserva action, target, swap e identificador oculto del prospecto.'
);
$assert(
    $quickModal !== ''
        && str_contains($quickModal, 'name="interaction_type" data-core-select data-core-select-search="false" data-core-select-placeholder="Tipo"')
        && str_contains($quickModal, 'name="outcome" data-core-select data-core-select-search="false" data-core-select-placeholder="Resultado"')
        && str_contains($quickModal, 'name="summary" required')
        && str_contains($quickModal, 'name="next_step"')
        && str_contains($quickModal, 'name="next_step_at" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-presets="now,+1h,+1d,clear" data-core-datepicker-enable-time="true" data-core-datepicker-alt-format="d/m/Y H:i" data-core-datepicker-value-format="Y-m-d\\TH:i" data-core-datepicker-placeholder="Próximo paso"'),
    'La actividad rápida conserva todos los campos y primitives CoreSelect/CoreDatepicker.'
);
$assert(
    $quickModal !== ''
        && str_contains($quickModal, 'data-core-pines-modal-root="1"')
        && str_contains($quickModal, 'data-core-pines-modal-variant="settings"')
        && str_contains($quickModal, 'data-core-pines-modal-size="wide"')
        && str_contains($quickModal, 'hidden')
        && str_contains($quickModal, 'aria-hidden="true"')
        && str_contains($quickModal, 'core-pines-modal core-pines-modal--settings core-pines-modal--wide'),
    'La raíz de actividad rápida adopta Modal CorePines settings wide.'
);
$assert(
    $quickModal !== ''
        && str_contains($quickModal, 'data-core-pines-modal-backdrop="1"')
        && str_contains($quickModal, 'core-pines-modal__viewport')
        && str_contains($quickModal, 'role="dialog"')
        && str_contains($quickModal, 'aria-modal="true"')
        && str_contains($quickModal, 'aria-labelledby="prospect-quick-activity-modal-title"')
        && str_contains($quickModal, 'tabindex="-1"')
        && str_contains($quickModal, 'data-core-pines-modal-dialog="1"'),
    'El diálogo, viewport y backdrop siguen el contrato accesible de CorePines.'
);
$assert(
    $quickModal !== ''
        && str_contains($quickModal, 'core-pines-modal__header')
        && str_contains($quickModal, 'id="prospect-quick-activity-modal-title"')
        && str_contains($quickModal, 'core-pines-modal__description')
        && str_contains($quickModal, 'data-core-pines-modal-close="1"')
        && str_contains($quickModal, 'aria-label="Cerrar programación de actividad"')
        && str_contains($quickModal, 'focus-visible:ring-2 focus-visible:ring-tertiary/40'),
    'El encabezado declara título, descripción y cierre accesible con foco visible.'
);
$assert(
    $quickModal !== ''
        && str_contains($quickModal, 'core-pines-modal__form')
        && str_contains($quickModal, 'core-pines-modal__body')
        && str_contains($quickModal, '<label for="quick-activity-type">Tipo</label>')
        && str_contains($quickModal, 'id="quick-activity-type"')
        && str_contains($quickModal, '<label for="quick-activity-outcome">Resultado</label>')
        && str_contains($quickModal, 'id="quick-activity-outcome"')
        && str_contains($quickModal, '<label for="quick-activity-summary">Resumen</label>')
        && str_contains($quickModal, 'id="quick-activity-summary"')
        && str_contains($quickModal, '<label for="quick-activity-next-step">Siguiente paso</label>')
        && str_contains($quickModal, 'id="quick-activity-next-step"')
        && str_contains($quickModal, '<label for="quick-activity-next-step-at">Fecha de vencimiento</label>')
        && str_contains($quickModal, 'id="quick-activity-next-step-at"')
        && str_contains($quickModal, 'core-pines-modal__footer')
        && str_contains($quickModal, 'data-core-pines-modal-close="1"')
        && str_contains($quickModal, 'core-pines-modal__primary-action'),
    'El formulario settings conserva el grid y etiqueta todos sus controles y acciones.'
);
$assert(
    $quickTrigger !== ''
        && str_contains($quickTrigger, 'data-prospect-id="')
        && str_contains($quickTrigger, 'aria-label="Programar actividad"')
        && str_contains($quickTrigger, 'focus-visible:ring-2 focus-visible:ring-tertiary/40')
        && str_contains($quickTrigger, 'aria-hidden="true"')
        && str_contains($quickFlow, 'btn.dataset.prospectId'),
    'El trigger conserva el prospecto y tiene nombre accesible, foco visible e icono decorativo.'
);
$assert(
    $quickFlow !== ''
        && str_contains($quickFlow, 'if (!quickModal || !quickIdInput) return;')
        && str_contains($quickFlow, 'quickIdInput.value = id;')
        && str_contains($quickFlow, "window.CorePines.openModal('prospect-quick-activity-modal', { initialFocus: '#quick-activity-summary' });"),
    'openQuick valida, conserva el identificador seleccionado y abre con foco inicial CorePines.'
);
$assert(
    $quickFlow !== ''
        && !str_contains($quickFlow, 'closeQuick')
        && !str_contains($quickFlow, '[data-quick-activity-close]')
        && !str_contains($quickFlow, 'quickModal.classList.remove'),
    'La actividad rápida retira únicamente su ciclo vanilla de cierre y visibilidad.'
);
$assert(
    $routesModal !== ''
        && str_contains($routesModal, 'data-core-pines-modal-root="1"')
        && str_contains($routesModal, 'data-core-pines-modal-variant="settings"')
        && str_contains($view, "window.CorePines.openModal('prospect-routes-modal'")
        && !str_contains($view, 'routesModal?.classList.remove(\'hidden\')')
        && !str_contains($view, 'routesModal?.classList.add(\'hidden\')'),
    'El modal de rutas Kanban adopta CorePines y no conserva su ciclo vanilla.'
);

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
