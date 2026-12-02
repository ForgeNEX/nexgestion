<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$viewPath = $root . '/modules/google_bussines/views/config.php';
$view = file_get_contents($viewPath);
if ($view === false) throw new RuntimeException('No se pudo leer Configuración de Google Business.');

$manifest = json_decode((string)file_get_contents($root . '/modules/google_bussines/manifest.json'), true);
if (!is_array($manifest)) throw new RuntimeException('No se pudo leer el manifest de Google Business.');
$actions = [];
foreach ((array)($manifest['actions'] ?? []) as $action) {
    if (isset($action['id'])) $actions[$action['id']] = $action;
}

$checks = [
    'permiso de lectura de configuración intacto' => str_contains($view, "gb_require('ver');"),
    'radios de proveedor usan variante choice y siguen ligados al estado Alpine' => str_contains($view, "ui_field_classes('choice')") && str_contains($view, 'x-model="prov"'),
    'todos los selects usan variante select de CoreField' => substr_count($view, "ui_field_classes('select', 'sm')") === 2 && str_contains($view, 'gb_input_cls([], \'model\')') === false,
    'selectores de modelos y frecuencia declaran CoreSelect nativo' => substr_count($view, 'data-core-select-engine="native"') === 2,
    'los tres modelos IA montan CoreSelect sin forzar motor buscable' => substr_count($view, 'name="model_<?= s($tk) ?>" data-core-select data-core-select-engine="native" data-core-select-search="false"') === 1,
    'etiquetas de controles transmiten IDs asociados' => str_contains($view, 'for="gb-ia-key-<?= s($pk) ?>"') && str_contains($view, 'id="gb-ia-key-<?= s($pk) ?>"')
        && str_contains($view, 'for="gb-radar-frequency"') && str_contains($view, 'id="gb-radar-frequency"')
        && str_contains($view, 'for="gb-company-name"') && str_contains($view, 'id="gb-company-name"'),
    'los cuatro botones usan CoreButton' => substr_count($view, 'ui_button_classes(') === 4,
    'guardado IA conserva la acción JSON y FormData' => str_contains($view, "ACTION('ia_config_save')") && str_contains($view, 'new FormData(f)'),
    'guardado radar/empresa conserva config_save y bloque' => str_contains($view, "ACTION('config_save')") && str_contains($view, 'name="bloque" value="radar"') && str_contains($view, 'name="bloque" value="empresa"'),
    'prueba de conexión conserva ia_test y usa configuración guardada' => str_contains($view, "ACTION('ia_test')") && str_contains($view, 'Probar conexión IA (configuración guardada)'),
    'la vista no usa el adaptador ambiguo de campo por defecto' => !str_contains($view, 'gb_input_cls('),
];

foreach (['config_save', 'ia_config_save', 'ia_test'] as $id) {
    $action = $actions[$id] ?? null;
    $checks["manifest conserva acción {$id}"] = is_array($action)
        && ($action['view'] ?? null) === 'gb_config'
        && ($action['permission'] ?? null) === 'gb_config.gestionar'
        && in_array('POST', (array)($action['methods'] ?? []), true);
}

$failures = [];
foreach ($checks as $label => $passed) {
    if (!$passed) $failures[] = $label;
}
if ($failures !== []) {
    fwrite(STDERR, 'FALLO — ' . implode('; ', $failures) . PHP_EOL);
    exit(1);
}

echo 'OK — ' . count($checks) . ' contratos Core, acciones y payloads de Configuración verificados.' . PHP_EOL;
