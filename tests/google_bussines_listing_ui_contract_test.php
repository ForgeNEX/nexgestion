<?php
declare(strict_types=1);

function s(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

require_once dirname(__DIR__) . '/modules/google_bussines/includes/ui.php';

$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) $failures[] = $message;
};

$tabs = gb_tabs([
    'datos' => ['label' => 'Datos', 'url' => 'router.php?view=gb_listing&id=7&tab=datos'],
    'horarios' => ['label' => 'Horarios', 'url' => 'router.php?view=gb_listing&id=7&tab=horarios', 'count' => 2],
], 'horarios');
$assert(str_contains($tabs, 'aria-current="page"'), 'La pestaña activa usa aria-current.');
$assert(str_contains($tabs, 'ui-selectable--tab'), 'Las pestañas consumen la primitiva seleccionable.');
$assert(str_contains($tabs, 'hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"'), 'Las pestañas conservan el contrato HTMX.');
$assert(str_contains($tabs, 'router.php?view=gb_listing&amp;id=7&amp;tab=horarios'), 'La ruta de pestaña permanece disponible en href escapado.');

$selectClass = gb_input_cls([], 'estado', 'select');
$textareaClass = gb_input_cls([], 'descripcion', 'textarea');
$assert($selectClass !== '' && $textareaClass !== '', 'gb_input_cls devuelve una clase de piel para variantes específicas.');
$assert(str_contains(gb_input_cls(['nombre' => 'Requerido'], 'nombre'), 'gb-invalid'), 'El gancho legado de error se conserva.');
$uiSource = file_get_contents(dirname(__DIR__) . '/modules/google_bussines/includes/ui.php');
$assert($uiSource !== false && str_contains($uiSource, 'ui_field_classes($variant, \'sm\', $width)'), 'gb_input_cls delega variante y ancho al contrato Core.');

$progress = gb_completitud_bar(140);
$assert(str_contains($progress, 'data-ds-component="progress"'), 'Completitud declara el componente CoreStates.');
$assert(str_contains($progress, 'data-ds-accent-role="indicator"'), 'La barra delega el acento al indicador semántico.');
$assert(str_contains($progress, 'aria-valuenow="100"'), 'El progreso limita valores al rango accesible 0–100.');

$viewPath = dirname(__DIR__) . '/modules/google_bussines/views/listing.php';
$source = file_get_contents($viewPath);
$assert($source !== false, 'La vista gb_listing existe.');
if ($source !== false) {
    foreach ([
        'permiso conservado' => "gb_require('ver');",
        'guardado NAP conserva acción' => '&tab=datos&action=listing_save',
        'guardado de horarios conserva acción' => '&tab=horarios&action=horario_save',
        'target HTMX del formulario conservado' => 'hx-target="#main-content" hx-swap="innerHTML"',
        'payload de identidad conservado' => 'name="id" value="<?= $id ?>"',
        'categorías conservan el payload JSON' => 'name="categorias_secundarias"',
        'atributos conservan el nombre de campo' => 'name="atributos[]"',
        'selectores declaran CoreSelect' => 'data-core-select',
        'select grande declara PineUI' => 'data-core-select-engine="pines"',
        'select usa la variante Core correcta' => "ui_field_classes('select', 'sm')",
        'textarea usa la variante Core correcta' => "ui_field_classes('textarea', 'sm')",
        'horarios conservan ancho auto con primitivas Core' => "ui_field_classes('text', 'sm', 'auto')",
        'atributos usan estado seleccionado declarativo' => ':data-selected="selected.toString()"',
        'botón de guardado usa la primitiva' => "ui_button_classes('primary', 'md')",
    ] as $label => $needle) {
        $assert(str_contains($source, $needle), $label . '.');
    }
}

$listingsPath = dirname(__DIR__) . '/modules/google_bussines/views/listings.php';
$listings = file_get_contents($listingsPath);
$assert($listings !== false, 'La vista gb_listings existe.');
if ($listings !== false) {
    $assert(substr_count($listings, "ui_field_classes('select', 'sm')") === 3, 'Los tres selectores de alta declaran la variante CoreSelect correcta.');
    $assert(substr_count($listings, 'data-core-select') === 7, 'Los filtros y selectores de alta declaran el mount CoreSelect.');
    $assert(substr_count($listings, "ui_field_classes('text', 'sm')") === 6, 'Los cinco campos de texto de alta y la búsqueda usan la variante CoreField text.');
    $assert(substr_count($listings, 'ui_button_classes(') === 11, 'Las once acciones de la vista usan variantes de CoreButton.');
    $assert(substr_count($listings, 'data-core-pines-modal-root="1"') === 2, 'Alta e importación se montan como raíces CorePines Modal.');
    $assert(substr_count($listings, 'data-core-pines-modal-dialog="1" class=') === 2, 'Ambos overlays declaran diálogos accesibles.');
    $assert(substr_count($listings, 'data-core-pines-modal-close="1"') >= 5, 'Los modales tienen cierres explícitos además de Escape.');
    $assert(str_contains($listings, 'window.CorePines.openModal(modal'), 'El ciclo de vida de overlay usa la API CorePines.');
    $assert(str_contains($listings, 'window.CoreFilePond.remount(modal)'), 'El selector CSV remonta FilePond al abrir el modal portalizado.');
    $assert(str_contains($listings, 'data-core-filepond-max-file-size="5MB"') && str_contains($listings, 'data-core-filepond-store-as-file="true"'), 'CoreFilePond conserva el límite CSV y el input fuente.');
    $assert(!str_contains($listings, 'x-show="modalAlta"') && !str_contains($listings, 'x-show="modalImport"'), 'Los overlays no dependen de estado Alpine del ancestro que se portaliza.');
    foreach ([
        'acción de alta y fallback conservados' => 'action="router.php?view=gb_listings&action=listing_save"',
        'target HTMX del alta conservado' => 'hx-target="#main-content" hx-swap="innerHTML"',
        'región parcial conserva outerHTML' => 'hx-target="#gb-listings-region" hx-swap="outerHTML"',
        'upload conserva el nombre de fichero' => "fd.append('fichero', file)",
        'apertura tras error de validación preservada' => "if (<?= \$altaAbierto === 'true' ? 'true' : 'false' ?>)",
        'commit conserva el payload JSON' => "{ rows: JSON.stringify(self.validas) }",
        'eliminación conserva el endpoint' => "action=listing_delete",
        'validación visual conserva el gancho' => "' gb-invalid'",
    ] as $label => $needle) {
        $assert(str_contains($listings, $needle), $label . '.');
    }
}

if ($failures !== []) {
    fwrite(STDERR, "FALLO — " . implode(' ', $failures) . PHP_EOL);
    exit(1);
}

echo "OK — contratos Core, Alpine, datos y navegación de gb_listing/gb_listings verificados." . PHP_EOL;
