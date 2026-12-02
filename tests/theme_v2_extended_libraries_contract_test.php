<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use App\Themes\ThemeCompiler;
use App\Themes\ThemeResolver;

$root = dirname(__DIR__);
$schema = (string) file_get_contents($root . '/src/Themes/ThemeSchema.php');
$runtime = (string) file_get_contents($root . '/assets/css/theme-runtime-v2.css');
$richEditor = (string) file_get_contents($root . '/assets/js/core-rich-editor.js');
$pines = (string) file_get_contents($root . '/assets/css/core-pines.css');
$studioService = (string) file_get_contents($root . '/src/Themes/ThemeStudioService.php');
$studioView = (string) file_get_contents($root . '/views/partials/theme_studio.php');
$admin = (string) file_get_contents($root . '/admin.php');
$foundation = json_decode((string) file_get_contents($root . '/themes/nexo-foundation.json'), true);

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$expectedComponents = ['richEditor', 'tagInput', 'calendar', 'dataGrid'];
foreach ($expectedComponents as $component) {
    $assert(
        str_contains($schema, "'{$component}' => ["),
        "ThemeSchema declara component.{$component}."
    );
    $assert(
        isset($foundation['tokens']['component'][$component])
            && is_array($foundation['tokens']['component'][$component]),
        "Nexo Foundation concreta visualmente component.{$component}."
    );
}

$resolved = (new ThemeResolver())->resolve([
    'schemaVersion' => '2.0',
    'extends' => 'enterprise',
    'tokens' => [],
]);
$variables = (new ThemeCompiler())->compileVariables($resolved['tokens'] ?? []);
foreach (['richeditor', 'taginput', 'calendar', 'datagrid'] as $component) {
    $hasCompiledVariable = false;
    foreach (array_keys($variables) as $variable) {
        if (str_starts_with($variable, '--ds-component-' . $component . '-')) {
            $hasCompiledVariable = true;
            break;
        }
    }
    $assert($hasCompiledVariable, "El compilador publica variables para component.{$component}.");
}

$assert(
    str_contains($richEditor, "setAttribute('data-core-rich-editor', '1')"),
    'CoreRichEditor publica una raíz estable para el bridge visual.'
);
$assert(
    str_contains($runtime, 'html[data-ds-v2="1"] [data-core-rich-editor="1"]')
        && str_contains($runtime, '--ds-component-richeditor-toolbarbackground')
        && str_contains($runtime, 'color: var(--ds-component-richeditor-markercontent)'),
    'El runtime conecta Editor.js con component.richEditor.'
);
$assert(
    str_contains($runtime, 'html[data-ds-v2="1"] .tagify')
        && str_contains($runtime, '--ds-component-taginput-tagbackground')
        && str_contains($runtime, 'html[data-ds-v2="1"] .tagify__dropdown'),
    'El runtime conecta CoreTagify y su dropdown portalizado con component.tagInput.'
);
$assert(
    str_contains($runtime, 'html[data-ds-v2="1"] .fc')
        && str_contains($runtime, '--fc-today-bg-color: var(--ds-component-calendar-todaybackground)'),
    'El runtime conecta FullCalendar con component.calendar sin cambiar sus eventos.'
);
$assert(
    str_contains($runtime, 'html[data-ds-v2="1"] .tabulator')
        && str_contains($runtime, '--ds-component-datagrid-headerbackground')
        && str_contains($runtime, '.tabulator-popup-container'),
    'El runtime conecta Tabulator y sus overlays con component.dataGrid.'
);
$assert(
    str_contains($runtime, '--core-pines-rating-focus-shadow: var(--ds-component-rating-focusshadow)')
        && str_contains($pines, '[data-star-value]:focus-visible'),
    'El foco visible de Rating consume el token ya declarado por Theme V2.'
);

$assert(
    str_contains($studioService, "'select_option_selected' => ['component', 'select', 'optionSelected']")
        && !str_contains($studioService, "'select_option_selected' => ['component', 'select', 'optionSelectedBackground']"),
    'Theme Studio persiste el token Select canónico y no una ruta inerte.'
);
foreach (['rich_editor_background', 'tag_input_tag_background', 'calendar_today_background', 'data_grid_header_background'] as $field) {
    $assert(
        str_contains($studioService, "'{$field}' =>") && str_contains($studioView, "'{$field}' =>"),
        "Theme Studio expone y persiste el control curado {$field}."
    );
}
$previewFamilies = [
    'rich-editor' => '--ds-component-richeditor-toolbarbackground',
    'tag-input' => '--ds-component-taginput-tagbackground',
    'calendar' => '--ds-component-calendar-todaybackground',
    'data-grid' => '--ds-component-datagrid-headerbackground',
];
foreach ($previewFamilies as $family => $variable) {
    $assert(
        str_contains($studioView, 'data-theme-library-preview="' . $family . '"')
            && str_contains($studioView, $variable),
        "Theme Studio representa visualmente {$family} con su token canónico."
    );
}
$assert(
    str_contains($admin, 'data-ds-appearance=')
        && str_contains($admin, '<meta name="theme-color" content="<?php echo s($theme_browser_color); ?>">'),
    'El shell publica apariencia y color del navegador desde el tema activo.'
);

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
