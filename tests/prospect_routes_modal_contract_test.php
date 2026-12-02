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

$routesModal = $between($view, '<div id="prospect-routes-modal"', '<script>');
$routesFlow = $between($view, 'const routesModal = document.getElementById(\'prospect-routes-modal\');', '    })();');
$triggerMatches = [];
preg_match('/<button\\b[^>]*data-followup-routes-open="1"[^>]*>.*?<\\/button>/s', $view, $triggerMatches);
$trigger = (string) ($triggerMatches[0] ?? '');

$assert(
    $routesModal !== ''
        && str_contains($routesModal, 'hx-post="router.php?view=prospectos&modo=seguimiento&action=save_followup_routes"')
        && str_contains($routesModal, 'hx-target="#main-content"')
        && str_contains($routesModal, 'hx-swap="innerHTML"')
        && str_contains($routesModal, 'id="prospect-routes-form"')
        && str_contains($routesModal, 'name="routes_json" id="prospect-routes-json"')
        && str_contains($routesModal, 'id="prospect-routes-list"')
        && str_contains($routesModal, 'id="prospect-route-add"'),
    'Rutas conserva action, HTMX, IDs y campo JSON del dominio.'
);
$assert(
    $routesFlow !== ''
        && str_contains($routesFlow, 'const bindRouteItem = (item) =>')
        && str_contains($routesFlow, "item.setAttribute('draggable', 'true');")
        && str_contains($routesFlow, "item.addEventListener('dragstart'")
        && str_contains($routesFlow, "item.addEventListener('dragend'")
        && str_contains($routesFlow, "routesList?.addEventListener('dragover'")
        && str_contains($routesFlow, "item.querySelectorAll('[data-route-move]').forEach((button) =>")
        && str_contains($routesFlow, "button.addEventListener('click', () =>")
        && str_contains($routesFlow, "const direction = button.dataset.routeMove;")
        && str_contains($routesFlow, 'const collectRoutesPayload = () =>')
        && str_contains($routesFlow, 'routesForm?.addEventListener(\'submit\'')
        && str_contains($routesFlow, 'routesForm?.addEventListener(\'htmx:configRequest\'')
        && str_contains($routesFlow, 'event.detail.parameters.routes_json = payload;'),
    'Alta, edición, quitar, drag, payload, submit y configRequest se conservan.'
);
$assert(
    $routesModal !== ''
        && str_contains($routesModal, 'data-core-pines-modal-root="1"')
        && str_contains($routesModal, 'data-core-pines-modal-variant="settings"')
        && str_contains($routesModal, 'data-core-pines-modal-size="wide"')
        && str_contains($routesModal, 'hidden')
        && str_contains($routesModal, 'aria-hidden="true"')
        && str_contains($routesModal, 'core-pines-modal core-pines-modal--settings core-pines-modal--wide'),
    'La raíz de rutas adopta Modal CorePines settings wide.'
);
$assert(
    $routesModal !== ''
        && str_contains($routesModal, 'data-core-pines-modal-backdrop="1"')
        && str_contains($routesModal, 'core-pines-modal__viewport')
        && str_contains($routesModal, 'role="dialog"')
        && str_contains($routesModal, 'aria-modal="true"')
        && str_contains($routesModal, 'aria-labelledby="prospect-routes-modal-title"')
        && str_contains($routesModal, 'tabindex="-1"')
        && str_contains($routesModal, 'data-core-pines-modal-dialog="1"'),
    'Dialog, viewport y backdrop siguen el contrato accesible de CorePines.'
);
$assert(
    $routesModal !== ''
        && str_contains($routesModal, 'core-pines-modal__header')
        && str_contains($routesModal, 'id="prospect-routes-modal-title"')
        && str_contains($routesModal, 'core-pines-modal__description')
        && str_contains($routesModal, 'data-core-pines-modal-close="1"')
        && str_contains($routesModal, 'aria-label="Cerrar ajuste de rutas"')
        && str_contains($routesModal, 'focus-visible:ring-2 focus-visible:ring-tertiary/40'),
    'Header y cierre de rutas son contractuales y tienen foco visible.'
);
$assert(
    $routesModal !== ''
        && str_contains($routesModal, 'core-pines-modal__form')
        && str_contains($routesModal, 'core-pines-modal__body')
        && str_contains($routesModal, 'aria-label="Nombre de la ruta"')
        && str_contains($routesModal, 'data-route-move="up" aria-label="Subir ruta"')
        && str_contains($routesModal, 'data-route-move="down" aria-label="Bajar ruta"')
        && str_contains($routesModal, 'aria-hidden="true">⋮⋮')
        && !str_contains($routesModal, 'placeholder="Etiqueta"')
        && str_contains($routesModal, 'overflow-y-auto')
        && str_contains($routesModal, 'overscroll-contain')
        && str_contains($routesModal, 'min-w-0')
        && str_contains($routesModal, 'core-pines-modal__footer')
        && str_contains($routesModal, 'core-pines-modal__primary-action'),
    'El formulario mantiene controles, scroll/overscroll y layout resistente a nombres largos.'
);
// El foco visible del trigger ya no se escribe en la vista: desde el lote de la
// primitiva de boton, la clase la resuelve `ui_button_classes()` (helpers.php),
// que incluye `focus-visible:ring-2 focus-visible:ring-tertiary/40`. Se
// comprueba en el SITIO donde ahora vive, no en el marcado.
require_once $root . '/helpers.php';
$triggerFocus = str_contains($trigger, 'focus-visible:ring-2 focus-visible:ring-tertiary/40')
    || (
        preg_match('/ui_button_classes\(\s*\'([a-z]+)\'\s*,\s*\'([a-z]+)\'/', $trigger, $triggerCall) === 1
        && str_contains(ui_button_classes($triggerCall[1], $triggerCall[2]), 'focus-visible:ring-2 focus-visible:ring-tertiary/40')
    );
$assert(
    $trigger !== ''
        && $triggerFocus
        && str_contains($trigger, 'type="button"'),
    'El trigger Ajustar rutas conserva su acción y foco visible.'
);
$assert(
    $routesFlow !== ''
        && str_contains($routesFlow, "window.CorePines.openModal('prospect-routes-modal', { initialFocus: '#prospect-route-add' });")
        && !str_contains($routesFlow, '[data-followup-routes-close]')
        && !str_contains($routesFlow, 'routesModal?.classList.remove')
        && !str_contains($routesFlow, 'routesModal?.classList.add'),
    'La apertura usa CorePines sin listeners ni clases vanilla de rutas.'
);
$assert(
    str_contains($view, 'id="prospect-quick-activity-modal" data-core-pines-modal-root="1"')
        && str_contains($view, 'id="prospects-tags-modal" data-core-pines-modal-root="1"')
        && str_contains($view, "window.CorePines.openModal('prospect-quick-activity-modal'")
        && str_contains($view, "window.CorePines.openModal('prospects-tags-modal'"),
    'Actividad rápida y etiquetas permanecen CorePines al migrar rutas.'
);

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
