<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$pines = (string) file_get_contents($root . '/assets/js/core-pines.js');
$pinesContract = (string) file_get_contents($root . '/PROMPTS/arquitectura/CONTRATO_CORE_PINES.md');
$css = (string) file_get_contents($root . '/assets/css/core-pines.css');
$view = (string) file_get_contents($root . '/views/prospectos_etiquetas.php');
$configApi = (string) file_get_contents($root . '/views/configuracion_api.php');
$workReports = (string) file_get_contents($root . '/modules/work_reports/views/list.php');
$moduleDemo = (string) file_get_contents($root . '/modules/modulo-prueba/views/panel.php');

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$assert(str_contains($pines, 'openModal: openModal') && str_contains($pines, 'closeModal: closeModal'), 'CorePines publica el contrato de apertura y cierre de Modal.');
$assert(str_contains($pines, 'mountModals: mountModals') && str_contains($pines, 'htmx:afterSwap'), 'Modal se monta de forma idempotente tras swaps HTMX.');
$assert(str_contains($pines, 'aria-hidden') && str_contains($pines, 'modalReturnFocus'), 'Modal conserva semántica aria y el foco que abrió el diálogo.');
$assert(str_contains($pines, 'event.key !== "Tab"') && str_contains($pines, 'closeTopmostModal'), 'Modal implementa trampa de foco y cierre Escape del diálogo superior.');
// El descarte por overlay se retiro entero: ver tests/modal_dismissal_contract_test.php.
// `corePinesModalDismissible` sobrevive para gobernar Escape.
$assert(str_contains($pines, 'corePinesModalDismissible') && !str_contains($pines, 'dismissFromOverlay'), 'Modal no se descarta por overlay y conserva el interruptor declarativo de Escape.');
$assert(str_contains($pinesContract, 'El backdrop y la viewport no cierran el diálogo') && str_contains($pinesContract, '`Escape` sí, salvo `data-core-pines-modal-dismissible="false"`') && !str_contains($pinesContract, 'Por defecto el clic fuera del diálogo y Escape cierran'), 'La tabla contractual coincide con el runtime sobre backdrop y Escape.');
$assert(str_contains($pines, 'portalModalRoot(root)') && str_contains($pines, 'document.body.appendChild(root)'), 'Modal se portaliza al body para escapar de los stacking contexts del workspace.');
$assert(str_contains($pines, 'htmx:beforeSwap') && str_contains($pines, 'closeModalsForSwap'), 'Un swap HTMX que elimina la vista cierra y limpia el modal portalizado.');
$assert(str_contains($css, '.core-pines-modal[hidden]') && str_contains($css, 'body.core-pines-modal-open'), 'La capa CSS oculta el modal y bloquea el scroll del body mientras está abierto.');
$assert(str_contains($css, '.core-pines-modal--settings .core-pines-modal__field[hidden]') && str_contains($css, 'display: none !important;'), 'Los campos settings respetan el atributo hidden frente a su display grid.');
$assert(str_contains($css, 'max-width: 32rem !important') && str_contains($css, 'overflow: hidden'), 'El diálogo mantiene un ancho acotado y evita el scroll duplicado del viewport.');
$assert(str_contains($css, '.core-pines-modal__body::-webkit-scrollbar') && str_contains($css, 'scrollbar-width: none'), 'El cuerpo conserva el scroll por rueda/teclado sin mostrar la barra nativa discordante.');
$assert(str_contains($view, 'data-core-pines-modal-root="1"') && str_contains($view, 'role="dialog"') && str_contains($view, 'aria-modal="true"'), 'El piloto declara la raíz modal y el diálogo accesible.');
$assert(str_contains($view, 'data-core-pines-modal-backdrop="1"') && str_contains($view, 'data-core-pines-modal-close="1"'), 'El piloto delega backdrop y botones de cierre en CorePines.');
$assert(str_contains($view, 'id="label-modal-form"') && str_contains($view, 'hx-post="router.php?view=prospectos_etiquetas&action=create"') && str_contains($view, 'hx-target='), 'El piloto conserva formulario, endpoint y target HTMX del dominio.');
$assert(str_contains($view, 'CorePines.openModal') && str_contains($view, 'CorePines.closeModal'), 'La vista usa CorePines y sólo conserva fallback defensivo.');
$assert(str_contains($configApi, "window.CorePines.openModal('modal-new-key'") && str_contains($configApi, 'data-core-pines-modal-root="1"'), 'Configuración API abre la nueva API Key mediante el Modal CorePines.');
$assert(str_contains($configApi, 'aria-labelledby="modal-new-key-title"') && str_contains($configApi, 'data-core-pines-modal-close="1"'), 'El piloto visible de Configuración tiene diálogo accesible y cierre contractual.');
$assert(str_contains($configApi, 'core-pines-modal--settings') && str_contains($configApi, 'core-pines-modal__header') && str_contains($configApi, 'core-pines-modal__footer'), 'El piloto visible de Configuración usa la composición visual CorePines de settings.');
$assert(str_contains($css, '.core-pines-modal--settings .core-pines-modal__header') && str_contains($css, '.core-pines-modal--settings .core-pines-modal__scope-list'), 'CorePines centraliza la piel visual del piloto sin estilos inline de la superficie.');
$assert(str_contains($css, '.core-pines-modal__primary-action') && str_contains($css, '.core-pines-modal__secondary-action') && str_contains($css, '.core-pines-modal__danger-action'), 'Modal define acciones primaria, secundaria y destructiva en el contrato central.');
$assert(str_contains($css, 'min-width: 2.35rem') && str_contains($css, 'justify-content: center'), 'El cierre del modal tiene objetivo táctil y alineación visibles desde CorePines.');
/*
 * La piel del control heredado sigue AQUI, pero acotada con `:not(.ui-field)`:
 * la primitiva `ui_field_classes()` es ahora el origen del campo y esta hoja
 * sostiene solo el marcado que todavia no delega -las 52 apariciones de
 * `core-pines-modal__input` en `modules/` entre ellas-. Se exige que siga
 * viva: acotar no es borrar, y si alguien limpiara el bloque esos modales se
 * quedarian sin piel EN SILENCIO.
 */
$assert(str_contains($css, '.core-pines-modal--settings .core-pines-modal__input:not(.ui-field):disabled') && str_contains($css, '.core-pines-modal--settings .core-pines-modal__editor .codex-editor__redactor') && str_contains($css, 'background: var(--color-neutral, #f8fafc);'), 'Los controles editables usan la superficie neutra del tema y los readonly/editor tienen estados visuales explícitos.');
$assert(str_contains($configApi, "window.CorePines.closeModal('modal-new-key')") && !str_contains($configApi, "document.getElementById('modal-new-key').classList.remove('hidden')"), 'El flujo HTMX de API Key no vuelve a abrir/cerrar el modal con vanilla local.');
$assert(str_contains($configApi, "window.CorePines.openModal('modal-edit-key'") && str_contains($configApi, 'data-core-pines-modal-root="1"') && str_contains($configApi, 'id="modal-edit-key-title"'), 'La edición de API Key adopta el root Modal CorePines accesible.');
$assert(str_contains($configApi, 'data-api-key-edit="1"') && str_contains($configApi, 'name="key_id"') && str_contains($configApi, 'value="update_api_key"'), 'La edición conserva el rellenado de key_id y el contrato update_api_key.');
$assert(!str_contains($configApi, "modal-edit-key').classList") && !str_contains($configApi, 'data-api-key-close'), 'La edición no conserva apertura/cierre vanilla local del modal.');
$assert(str_contains($configApi, "window.CorePines.openModal('modal-new-webhook'") && str_contains($configApi, 'id="modal-new-webhook" data-core-pines-modal-root="1"'), 'Nuevo Webhook adopta el root Modal CorePines desde su entrada normal.');
$assert(str_contains($configApi, 'value="create_webhook"') && str_contains($configApi, 'name="wh_events[]"') && str_contains($configApi, 'hx-target="#config-seccion"'), 'Nuevo Webhook conserva endpoint, eventos y target HTMX.');
$assert(str_contains($configApi, 'core-pines-modal__choice-list') && str_contains($configApi, "window.CorePines.closeModal('modal-new-webhook')") && !str_contains($configApi, "modal-new-webhook').classList"), 'Nuevo Webhook usa la composición settings y no conserva cierre vanilla local.');
$assert(str_contains($configApi, "window.CorePines.openModal('modal-edit-webhook'") && str_contains($configApi, 'id="modal-edit-webhook" data-core-pines-modal-root="1"') && str_contains($configApi, 'id="modal-edit-webhook-title"'), 'Editar Webhook adopta el root Modal CorePines accesible.');
$assert(str_contains($configApi, 'data-webhook-edit="1"') && str_contains($configApi, 'name="wh_id"') && str_contains($configApi, 'value="update_webhook"') && str_contains($configApi, 'name="wh_is_active"'), 'Editar Webhook conserva el rellenado, estado y contrato update_webhook.');
$assert(str_contains($configApi, "window.CorePines.closeModal('modal-edit-webhook')") && !str_contains($configApi, "modal-edit-webhook').classList") && !str_contains($configApi, 'data-webhook-close'), 'Editar Webhook no conserva apertura/cierre vanilla local.');
$assert(str_contains($workReports, 'data-tooltip-content="Ver detalle"') && !str_contains($workReports, 'data-core-pines-tooltip-message'), 'Work Reports usa el atributo Tooltip canónico.');
$assert(str_contains($moduleDemo, 'data-tooltip-content=') && !str_contains($moduleDemo, 'data-core-pines-tooltip-message'), 'Módulo de prueba usa el atributo Tooltip canónico.');

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
