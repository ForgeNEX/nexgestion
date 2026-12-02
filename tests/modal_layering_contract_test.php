<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$css = (string) file_get_contents($root . '/assets/css/crm-compact-base.css');
$calendar = (string) file_get_contents($root . '/views/calendario_fullcalendar.php');
$icons = (string) file_get_contents($root . '/assets/js/core-icons.js');
$datepicker = (string) file_get_contents($root . '/assets/js/core-datepicker.js');
$assetLoader = (string) file_get_contents($root . '/assets/js/core-asset-loader.js');
$admin = (string) file_get_contents($root . '/admin.php');

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$assert(str_contains($css, '--nxg-z-shell: 170'), 'El shell debe publicar una capa persistente para la topbar.');
$assert(str_contains($css, '--nxg-z-modal: 1000'), 'Los overlays modales deben estar por encima del shell persistente.');
// CRMUI-053: #sidebar-clickup-shell salió de esta capa. La elevación conjunta
// con la topbar sostenía los flyouts del rail, retirados en CRMUI-020d; sin
// ellos el shell es un hermano en flujo del lienzo en escritorio, no una capa
// flotante, así que ya no comparte --nxg-z-shell con la topbar. La propiedad
// que sigue protegida es que la topbar conserva su capa persistente (sus
// desplegables la necesitan) y que el sidebar NO vuelve a elevarse con ella.
$assert(
    preg_match('/@media \(min-width: 1024px\) \{\s*#workspace-header \{\s*z-index: var\(--nxg-z-shell\) !important;/', $css) === 1,
    'La topbar conserva en solitario la capa persistente --nxg-z-shell en escritorio.'
);
$assert(
    !preg_match('/#workspace-header,\s*#sidebar-clickup-shell\s*\{\s*z-index: var\(--nxg-z-shell\)/', $css),
    'El sidebar ClickUp ya no comparte la capa persistente con la topbar: no necesita quedar elevado sobre el lienzo sin flyouts.'
);
$assert(str_contains($admin, 'id="workspace-header"') && str_contains($admin, 'z-[170]'), 'La topbar declara su propia capa base.');
$assert(str_contains($css, '.fixed.inset-0[class*="z-"]:not(.hidden)'), 'Los modales legacy con z-50/z-80 deben entrar en el contrato global.');
$assert(str_contains($css, 'body.admin-workspace #main-content:has(') && str_contains($css, '.fixed.inset-0:not(.hidden)'), 'El contenedor de vistas debe elevarse cuando aloja un modal visible en Modo Admin.');
$assert(str_contains($css, ':not(#mobile-sidebar-backdrop)'), 'El backdrop del sidebar móvil debe quedar fuera de la capa global de modales.');
$assert(str_contains($css, '.fixed.inset-0[id*="overlay"]:not(.hidden)'), 'Los overlays con z-index inline también deben quedar cubiertos.');
$assert(str_contains($admin, 'id="mobile-sidebar-backdrop"'), 'El backdrop móvil debe tener un identificador estable para preservar la jerarquía del shell.');
$assert(str_contains($admin, 'id="workspace-header"'), 'La topbar debe conservar su entry point canónico.');
$assert(str_contains($admin, 'id="sidebar-clickup-shell"'), 'El sidebar ClickUp debe conservar su entry point canónico.');
$assert(str_contains($calendar, 'const syncCalendarOverlayState = () =>'), 'Calendario debe sincronizar el estado global de overlay.');
$assert(substr_count($calendar, 'syncCalendarOverlayState();') >= 6, 'Los tres modales de Calendario deben activar/desactivar el estado global.');
$assert(str_contains($calendar, "let eventTypeField = form.querySelector('select[name=\"event_type\"]');") && str_contains($calendar, "eventTypeField = form.elements.namedItem('event_type');") && str_contains($calendar, 'if (!(eventTypeField instanceof HTMLSelectElement))'), 'El boot del calendario resuelve el select real y tolera formularios parciales sin event_type.');
$assert(str_contains($calendar, "eventTypeField.innerHTML = '<option value=\"event\">Evento</option>") && str_contains($calendar, 'Se usará Evento por defecto.'), 'Un fragmento de calendario sin event_type conserva la agenda usando un tipo seguro.');
$assert(str_contains($calendar, 'deleteBtn?.addEventListener'), 'El boot del calendario tolera la ausencia del botón de borrado.');
$assert(str_contains($icons, 'var bindAfterSwap = function ()') && str_contains($icons, 'document.body.dataset.coreIconsBound'), 'El runtime de iconos espera a body antes de enlazar HTMX.');
$assert(str_contains($icons, "chart: 'chart-column'") && str_contains($icons, 'function normalizeIconName'), 'El runtime de iconos normaliza las claves legacy antes de llamar a Lucide.');
$assert(str_contains($admin, 'window.CoreIcons.mount(container);'), 'El refresco manual del topbar remonta sus iconos después de reemplazar el fragmento.');
$assert(str_contains($datepicker, 'var SPANISH_LOCALE = {') && str_contains($datepicker, 'return SPANISH_LOCALE;') && !str_contains($datepicker, "return 'es';"), 'Datepicker debe usar un locale español objeto aunque es.js aún no esté registrado.');
$assert(str_contains($datepicker, 'document.body.dataset.coreDatepickerBound') && str_contains($datepicker, 'document.addEventListener(\'DOMContentLoaded\', bindAfterSwap'), 'Datepicker debe esperar a body antes de enlazar HTMX.');
$assert(str_contains($assetLoader, 'window.flatpickr.l10ns && window.flatpickr.l10ns.es') && str_contains($assetLoader, "src.indexOf('flatpickr.min.js') >= 0"), 'El loader debe comprobar y cargar el locale español sin duplicar el bundle principal.');

echo "modal_layering_contract_test: OK\n";
