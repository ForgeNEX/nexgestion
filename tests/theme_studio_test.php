<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use App\Themes\ThemeStudioService;
use App\Themes\ThemeSchema;

$root = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'crm_theme_studio_' . bin2hex(random_bytes(4));
$themes = $root . DIRECTORY_SEPARATOR . 'themes';
$studio = $root . DIRECTORY_SEPARATOR . 'studio';
mkdir($themes, 0775, true);
$legacyTheme = [
    'slug' => 'robotics-lab',
    'name' => 'Robotics Lab',
    'description' => 'Fixture legacy para Theme Studio.',
    'tokens' => ThemeSchema::legacyDefaults(),
];
file_put_contents(
    $themes . DIRECTORY_SEPARATOR . 'robotics-lab.json',
    json_encode($legacyTheme, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL
);

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};
$delete = static function (string $path) use (&$delete): void {
    if (!is_dir($path)) {
        return;
    }
    foreach (scandir($path) ?: [] as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $target = $path . DIRECTORY_SEPARATOR . $item;
        is_dir($target) ? $delete($target) : @unlink($target);
    }
    @rmdir($path);
};

try {
    $service = new ThemeStudioService($themes, $studio);
    $catalog = $service->catalog();
    $assert(($catalog[0]['status'] ?? '') === 'legacy', 'Cataloga el tema original como legacy');
    $copyDraft = $service->saveDraft('robotics-lab', [
        'copy_name' => 'Robotics Lab Copy',
        'copy_slug' => 'robotics-lab-copy',
        'name' => 'Robotics Lab Copy',
        'preset' => 'enterprise',
    ]);
    $assert(($copyDraft['slug'] ?? '') === 'robotics-lab-copy', 'Permite crear copia v2 desde un legacy');
    $service->publish('robotics-lab-copy');
    $catalogAfterCopy = $service->catalog();
    $copyVisible = false;
    $legacyVisible = false;
    foreach ($catalogAfterCopy as $row) {
        if (($row['slug'] ?? '') === 'robotics-lab-copy') {
            $copyVisible = true;
        }
        if (($row['slug'] ?? '') === 'robotics-lab') {
            $legacyVisible = true;
        }
    }
    $assert($copyVisible, 'La copia publicada aparece en catálogo');
    $assert(!$legacyVisible, 'El legacy queda oculto cuando existe una copia que lo reemplaza');

    $draft = $service->createDraft('robotics-lab');
    $assert(($draft['schemaVersion'] ?? '') === '2.0', 'Crea borrador v2 desde legacy');
    $assert(($draft['meta']['migrationSource'] ?? '') === 'legacy', 'Conserva origen de migración');

    $saved = $service->saveDraft('robotics-lab', [
        'name' => 'Robotics Lab Migrated',
        'preset' => 'industrial',
        'color_tertiary' => '#155EEF',
        'status_special' => '#7F56D9',
        'data_series_2' => '#7F56D9',
        'sidebar_icon_color_mode' => 'palette',
        'sidebar_icon_color' => '#98A2B3',
        'sidebar_animated_icon_background' => '#172033',
        'sidebar_icon_clientes' => '#12B76A',
        'sidebar_icon_default' => '#84ADFF',
        'layout_dashboard' => 'dense-grid',
        'select_option_selected' => '#EAF1FF',
        'select_menu_background' => '#F8FAFC',
        'datepicker_selected' => '#155EEF',
        'slideover_backdrop' => '#0F172A',
        'floating_view_action_hover' => '#0F766E',
        'rich_editor_background' => '#FFFFFF',
        'rich_editor_toolbar_background' => '#EAF1FF',
        'tag_input_tag_background' => '#EAF1FF',
        'tag_input_accent' => '#2F63D9',
        'calendar_today_background' => '#EAF1FF',
        'calendar_event_background' => '#2F63D9',
        'data_grid_header_background' => '#25314A',
        'data_grid_row_hover' => '#EAF1FF',
    ]);
    $assert(($saved['extends'] ?? '') === 'industrial', 'Guarda preset del borrador');
    $assert(($saved['tokens']['primitive']['colors']['tertiary'] ?? '') === '#155EEF', 'Guarda foundations editadas');
    $assert(($saved['tokens']['semantic']['status']['special'] ?? '') === '#7F56D9', 'Guarda acento semántico especial');
    $assert(($saved['tokens']['semantic']['data']['series_2'] ?? '') === '#7F56D9', 'Guarda paleta de visualización');
    $assert(($saved['tokens']['component']['sidebar']['iconColorMode'] ?? '') === 'palette', 'Guarda el modo cromático de iconos');
    $assert(($saved['tokens']['component']['sidebar']['iconColor'] ?? '') === '#98A2B3', 'Guarda el color monocromo de iconos');
    $assert(($saved['tokens']['component']['sidebar']['animatedIconBackground'] ?? '') === '#172033', 'Guarda el fondo opcional de iconos animados.');
    $assert(($saved['tokens']['component']['sidebar']['iconPalette']['clientes'] ?? '') === '#12B76A', 'Guarda acento de icono por view-id');
    $assert(($saved['tokens']['component']['sidebar']['iconPalette']['default'] ?? '') === '#84ADFF', 'Guarda fallback de iconos para módulos');
    $assert(($saved['tokens']['component']['select']['optionSelected'] ?? '') === '#EAF1FF', 'Guarda el token canónico de opción Select activa.');
    $assert(($saved['tokens']['component']['select']['menuBackground'] ?? '') === '#F8FAFC', 'Guarda el token curado de menú Select.');
    $assert(($saved['tokens']['component']['datepicker']['selected'] ?? '') === '#155EEF', 'Guarda el token curado de fecha seleccionada.');
    $assert(($saved['tokens']['component']['slideover']['backdrop'] ?? '') === '#0F172A', 'Guarda el token curado de backdrop lateral.');
    $assert(($saved['tokens']['component']['floatingView']['actionHover'] ?? '') === '#0F766E', 'Guarda el token curado de acción flotante.');
    $assert(($saved['tokens']['component']['richEditor']['toolbarBackground'] ?? '') === '#EAF1FF', 'Guarda el token curado de toolbar del editor rico.');
    $assert(($saved['tokens']['component']['tagInput']['tagBackground'] ?? '') === '#EAF1FF', 'Guarda el token curado de chips Tagify.');
    $assert(($saved['tokens']['component']['calendar']['eventBackground'] ?? '') === '#2F63D9', 'Guarda el token curado de evento por defecto del calendario.');
    $assert(($saved['tokens']['component']['dataGrid']['headerBackground'] ?? '') === '#25314A', 'Guarda el token curado de cabecera Tabulator.');

    $service->publish('robotics-lab');
    $published = json_decode((string) file_get_contents($themes . DIRECTORY_SEPARATOR . 'robotics-lab.json'), true);
    $assert(($published['schemaVersion'] ?? '') === '2.0', 'Publica reemplazo v2');
    $versions = $service->versions('robotics-lab');
    $assert(count($versions) === 1, 'Archiva versión legacy anterior');
    $assert($service->draft('robotics-lab') === null, 'Retira borrador tras publicar');

    $service->rollback('robotics-lab', (string) ($versions[0]['file'] ?? ''));
    $rolledBack = json_decode((string) file_get_contents($themes . DIRECTORY_SEPARATOR . 'robotics-lab.json'), true);
    $assert(!isset($rolledBack['schemaVersion']), 'Rollback restaura versión legacy');
} finally {
    $delete($root);
}

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
