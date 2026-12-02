<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$view = (string) file_get_contents($root . '/views/prospectos.php');
$pines = (string) file_get_contents($root . '/assets/js/core-pines.js');
$createAction = (string) file_get_contents($root . '/actions/prospectos_etiquetas/create.php');
$updateAction = (string) file_get_contents($root . '/actions/prospectos_etiquetas/update.php');
$router = (string) file_get_contents($root . '/router.php');

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$catalogStart = strpos($view, 'let prospectLabelsCatalog =');
$catalogEnd = $catalogStart !== false ? strpos($view, ';', $catalogStart) : false;
$catalogSource = $catalogStart !== false && $catalogEnd !== false
    ? substr($view, $catalogStart, $catalogEnd - $catalogStart + 1)
    : '';

$tagsRendererStart = strpos($view, 'const renderProspectTagsModalList = () =>');
$tagsRendererEnd = $tagsRendererStart !== false ? strpos($view, 'const openProspectTagsModal = () =>', $tagsRendererStart) : false;
$tagsRenderer = $tagsRendererStart !== false && $tagsRendererEnd !== false
    ? substr($view, $tagsRendererStart, $tagsRendererEnd - $tagsRendererStart)
    : '';

$hostileName = '</script><img src=x onerror=alert(1)>&"\'';
$encoded = json_encode(
    [['name' => $hostileName]],
    JSON_UNESCAPED_UNICODE
        | JSON_UNESCAPED_SLASHES
        | JSON_HEX_TAG
        | JSON_HEX_AMP
        | JSON_HEX_APOS
        | JSON_HEX_QUOT
);

$assert(
    is_string($encoded)
        && !str_contains($encoded, '</script>')
        && !str_contains($encoded, '<img')
        && str_contains($encoded, '\\u003C/script\\u003E'),
    'La codificación elegida neutraliza terminadores de script y markup hostil.'
);
$assert(
    str_contains($catalogSource, 'json_encode($labels_payload')
        && str_contains($catalogSource, 'JSON_HEX_TAG')
        && str_contains($catalogSource, 'JSON_HEX_AMP')
        && str_contains($catalogSource, 'JSON_HEX_APOS')
        && str_contains($catalogSource, 'JSON_HEX_QUOT'),
    'El catálogo inline reutiliza el payload normalizado y aplica codificación contextual completa.'
);
$assert(
    str_contains($view, '$labels_payload = array_values(array_map(')
        && str_contains($view, "preg_match('/^#[0-9A-Fa-f]{6}$/', (string) (\$label['color'] ?? ''))")
        && str_contains($view, "'name' => trim((string) (\$label['name'] ?? ''))"),
    'La fuente reutilizada conserva el nombre y normaliza el color antes de llegar al DOM.'
);
$assert(
    $tagsRenderer !== ''
        && !str_contains($tagsRenderer, 'row.innerHTML')
        && str_contains($tagsRenderer, 'nameInput.value = String(tag.name || \'\')')
        && str_contains($tagsRenderer, 'colorInput.value = String(tag.color || \'#3B82F6\')'),
    'El editor de etiquetas asigna valores mediante propiedades DOM sin parsear HTML.'
);
$assert(
    str_contains($view, 'CorePines?.openAssignmentPicker')
        && str_contains($pines, 'label.textContent = String(item.label || "Elemento")')
        && str_contains($pines, 'isSafeAssignmentPickerColor(item.color)')
        && str_contains($pines, 'dot.style.setProperty("--core-pines-assignment-picker-item-color"'),
    'El asignador reutiliza la primitive core con sinks DOM específicos y validación de color.'
);
$assert(
    str_contains($createAction, 'INSERT INTO prospect_labels (name, color)')
        && str_contains($updateAction, 'UPDATE prospect_labels SET name = :name, color = :color')
        && str_contains($router, "'create_label' => 'prospectos.editar'")
        && str_contains($router, "'update_label' => 'prospectos.editar'"),
    'La corrección conserva persistencia y permisos existentes de las etiquetas.'
);

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
