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

$modal = $between($view, '<div id="prospect-quick-representative-modal"', '<script>');
$flow = $between($view, 'const repQuickAddBtn = document.getElementById(\'prospect-representative-quick-add\');', 'const setFormAction = (url) =>');
$successFlow = $between($flow, "        try {\n            const res = await fetch", '        } catch (error) {');
$errorFlow = $between($flow, '        } catch (error) {', '        } finally {');
$triggerMatches = [];
preg_match('/<button\\b[^>]*id="prospect-representative-quick-add"[^>]*>.*?<\\/button>/s', $view, $triggerMatches);
$trigger = (string) ($triggerMatches[0] ?? '');

$assert(
    $flow !== ''
        && str_contains($flow, "readCoreSelectValue(fields.prospectType, 'persona') !== 'empresa'")
        && str_contains($flow, "router.php?view=prospectos&action=create_representative&ajax=1")
        && str_contains($flow, "{ method: 'POST', body: fd }")
        && str_contains($flow, "['client_type','first_name','last_name1','last_name2','dni','phone','email']"),
    'El gate empresa, endpoint POST y payload de representante se preservan.'
);
$assert(
    $flow !== ''
        && str_contains($flow, 'prospectRepSelect.appendChild(opt);')
        && str_contains($flow, 'target.selected = true;')
        && str_contains($flow, 'target.dataset.name =')
        && str_contains($flow, 'target.dataset.email =')
        && str_contains($flow, 'prospectRepTagify.settings.whitelist = representativeWhitelist();')
        && str_contains($flow, 'syncProspectRepTagifyFromSelect();'),
    'La respuesta conserva inserción segura, selección, datasets y sincronización Tagify.'
);
$assert(
    $modal !== ''
        && str_contains($modal, 'data-core-pines-modal-root="1"')
        && str_contains($modal, 'data-core-pines-modal-variant="settings"')
        && str_contains($modal, 'data-core-pines-modal-size="wide"')
        && str_contains($modal, 'hidden')
        && str_contains($modal, 'aria-hidden="true"')
        && str_contains($modal, 'core-pines-modal core-pines-modal--settings core-pines-modal--wide'),
    'La raíz del representante rápido adopta Modal CorePines settings wide.'
);
$assert(
    $modal !== ''
        && str_contains($modal, 'data-core-pines-modal-backdrop="1"')
        && str_contains($modal, 'core-pines-modal__viewport')
        && str_contains($modal, 'role="dialog"')
        && str_contains($modal, 'aria-modal="true"')
        && str_contains($modal, 'aria-labelledby="prospect-quick-representative-modal-title"')
        && str_contains($modal, 'tabindex="-1"')
        && str_contains($modal, 'data-core-pines-modal-dialog="1"'),
    'El diálogo, viewport y backdrop siguen el contrato accesible de CorePines.'
);
$assert(
    $modal !== ''
        && str_contains($modal, 'core-pines-modal__header')
        && str_contains($modal, 'id="prospect-quick-representative-modal-title"')
        && str_contains($modal, 'core-pines-modal__description')
        && str_contains($modal, 'data-core-pines-modal-close="1"')
        && str_contains($modal, 'aria-label="Cerrar nuevo representante"')
        && str_contains($modal, 'focus-visible:ring-2 focus-visible:ring-tertiary/40'),
    'El header declara cierre contractual con nombre y foco visible.'
);
$assert(
    $modal !== ''
        && str_contains($modal, '<form id="prospect-quick-representative-form"')
        && str_contains($modal, 'core-pines-modal__form')
        && str_contains($modal, 'core-pines-modal__body')
        && str_contains($modal, '<label for="prospect-quick-representative-type">Tipo</label>')
        && str_contains($modal, 'id="prospect-quick-representative-type"')
        && str_contains($modal, 'name="client_type" data-core-select')
        && str_contains($modal, '<label for="prospect-quick-representative-first-name">Nombre</label>')
        && str_contains($modal, 'id="prospect-quick-representative-first-name"')
        && str_contains($modal, 'name="first_name" required')
        && str_contains($modal, 'id="prospect-quick-representative-dni"')
        && str_contains($modal, 'name="dni" data-core-mask="dni_nie"')
        && str_contains($modal, 'type="tel"')
        && str_contains($modal, 'data-core-mask="phone_es"')
        && str_contains($modal, 'type="email"')
        && str_contains($modal, 'data-core-mask="email_sanitize"')
        && str_contains($modal, 'role="status" aria-live="polite"')
        && str_contains($modal, 'core-pines-modal__footer')
        && str_contains($modal, 'type="submit" id="prospect-quick-representative-submit"'),
    'El formulario real conserva CoreSelect/máscaras, labels, feedback y submit accesible.'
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
        && str_contains($trigger, 'aria-label="Añadir representante"')
        && $triggerFocus
        && str_contains($trigger, 'type="button"'),
    'El trigger + tiene nombre accesible y foco visible.'
);
$assert(
    $flow !== ''
        && str_contains($flow, "window.CorePines.openModal('prospect-quick-representative-modal', { initialFocus: '#prospect-quick-representative-first-name' });")
        && str_contains($flow, 'window.requestAnimationFrame(() => {')
        && str_contains($flow, 'window.CoreSelect.remount(repQuickModal)')
        && str_contains($flow, "repQuickForm?.addEventListener('submit', async (event) =>")
        && str_contains($flow, 'event.preventDefault();')
        && str_contains($flow, 'repQuickForm.reset();')
        && str_contains($flow, "CoreSelect?.setValue(document.getElementById('prospect-quick-representative-type'), 'persona')")
        && !str_contains($flow, 'closeRepQuickModal')
        && !str_contains($flow, 'repQuickModal.classList')
        && !str_contains($flow, 'repQuickBackdrop?.addEventListener'),
    'La apertura enfoca y remonta CoreSelect; submit/limpieza sustituyen el ciclo vanilla.'
);
$assert(
    $successFlow !== ''
        && str_contains($successFlow, 'const data = await res.json().catch(() => ({}));')
        && str_contains($successFlow, 'if (!res.ok || !data || !data.ok)')
        && strpos($successFlow, 'syncProspectRepTagifyFromSelect();') < strpos($successFlow, 'resetRepQuickForm();')
        && strpos($successFlow, 'resetRepQuickForm();') < strpos($successFlow, "window.CorePines.closeModal('prospect-quick-representative-modal');")
        && $errorFlow !== ''
        && str_contains($errorFlow, 'showRepQuickFeedback(')
        && !str_contains($errorFlow, 'resetRepQuickForm()')
        && !str_contains($errorFlow, 'closeModal('),
    'La respuesta HTTP/JSON se valida y sólo el éxito limpia/cierra; el error conserva los datos.'
);
$assert(
    $modal !== ''
        && str_contains($modal, 'min-w-0')
        && str_contains($modal, 'overflow-y-auto')
        && str_contains($modal, 'overscroll-contain')
        && !str_contains($modal, 'placeholder='),
    'El modal evita placeholders redundantes y admite contenido largo con scroll contenido.'
);
$assert(
    str_contains($view, 'id="prospect-modal" data-core-pines-modal-root="1"')
        && str_contains($view, 'id="prospects-import-modal" data-core-pines-modal-root="1"')
        && str_contains($view, 'id="prospect-quick-activity-modal" data-core-pines-modal-root="1"')
        && str_contains($view, 'id="prospect-routes-modal" data-core-pines-modal-root="1"')
        && str_contains($view, 'id="prospects-tags-modal" data-core-pines-modal-root="1"'),
    'El modal principal, importación y los tres modales previos permanecen CorePines.'
);

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
