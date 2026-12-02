<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$view = (string)file_get_contents($root . '/modules/correduria_seguros/views/importacion.php');
$preview = (string)file_get_contents($root . '/modules/correduria_seguros/actions/imp_preview.php');
$commit = (string)file_get_contents($root . '/modules/correduria_seguros/actions/imp_commit.php');
$manifest = json_decode((string)file_get_contents($root . '/modules/correduria_seguros/manifest.json'), true);
$coreHelpers = (string)file_get_contents($root . '/helpers.php');
$failures = [];

foreach ([
    "ui_field_classes('choice')",
    'data-core-filepond data-core-filepond-allow-image-preview="false"',
    'data-core-filepond-store-as-file="true"',
    'data-core-filepond-multiple="false"',
    'data-core-filepond-max-files="1"',
    'data-core-filepond-max-file-size="16MB"',
    'accept=".csv,.txt"',
    "ui_button_classes('secondary', 'sm')",
    "ui_button_classes('primary', 'sm')",
    "fd.append('entity', entity())",
    "fd.append('file', f.files[0])",
    "action=imp_preview",
    "action=imp_commit",
    "{ target: '#main-content', swap: 'innerHTML' }",
] as $contract) {
    if (!str_contains($view, $contract)) $failures[] = 'Importación perdió un contrato UI/runtime: ' . $contract;
}

if (substr_count($view, "ui_button_classes('secondary', 'sm')") !== 4
    || substr_count($view, "ui_button_classes('primary', 'sm')") !== 2) {
    $failures[] = 'Las acciones estáticas y dinámicas deben proyectar cuatro variantes secondary y dos primary.';
}
if (!str_contains($view, "ui_badge_skin_classes('neutral', 'soft')")
    || !str_contains($view, "text-[10px] font-mono shrink-0")
    || !str_contains($view, ">L' + e.line")
    || !str_contains($coreHelpers, 'function ui_badge_skin_classes(')) {
    $failures[] = 'El número de línea de error delega color neutral al core y conserva su formato monoespaciado.';
}
if (preg_match('/(?:bg|text|border|divide|ring|hover:text|hover:bg|has-\[:checked\]:border|has-\[:checked\]:bg)-(?:slate|gray|indigo|blue|sky|emerald|green|amber|orange|red|rose|yellow|purple)-/', $view)) {
    $failures[] = 'Importación reintrodujo una clase de paleta física en vez de tokens Theme V2.';
}
foreach ([
    'has-[:checked]:border-tertiary/40 has-[:checked]:bg-tertiary/10',
    'data-ds-accent="success" data-ds-accent-role="text" class="px-3 py-2 text-right font-semibold"',
    "data-ds-accent=\"<?php echo (int)\$l['duplicate_rows'] ? 'warning' : 'neutral'; ?>\"",
    "data-ds-accent=\"<?php echo (int)\$l['error_rows'] ? 'danger' : 'neutral'; ?>\"",
    'data-ds-tone="warning"',
    'data-ds-accent="danger" data-ds-accent-role="text"',
] as $semanticContract) {
    if (!str_contains($view, $semanticContract)) $failures[] = 'Importación perdió un estado visual semántico: ' . $semanticContract;
}
if (preg_match('/<input\b[^>]*\btype="file"[^>]*\bdata-core-filepond(?:\s|=|>)/i', $view) !== 1) {
    $failures[] = 'El único selector de archivo debe montar CoreFilePond.';
}
if (preg_match('/<input\b[^>]*\btype="file"[^>]*\bclass="[^"]*ui_field_classes/i', $view)) {
    $failures[] = 'El input fuente de CoreFilePond no debe recibir la geometría file de CoreForm.';
}
if (!str_contains($preview, "\$_FILES['file']") || !str_contains($preview, "\$_POST['entity']")) {
    $failures[] = 'imp_preview debe seguir recibiendo file y entity con sus nombres actuales.';
}
if (!str_contains($commit, "\$_POST['token']")) {
    $failures[] = 'imp_commit debe seguir recibiendo el token de previsualización.';
}

$viewPermissions = [];
$actions = [];
foreach (($manifest['views'] ?? []) as $entry) {
    if (($entry['id'] ?? '') === 'correduria_importacion') $viewPermissions = $entry['permissions'] ?? [];
}
foreach (($manifest['actions'] ?? []) as $entry) {
    if (in_array(($entry['id'] ?? ''), ['imp_template', 'imp_preview', 'imp_commit', 'imp_errors', 'imp_export'], true)) {
        $actions[$entry['id']] = $entry;
    }
}
if (!in_array('importar', $viewPermissions, true) || !in_array('exportar', $viewPermissions, true)) {
    $failures[] = 'La vista cambió sus permisos declarados.';
}
foreach ([
    'imp_template' => ['correduria_importacion.importar', ['POST', 'GET']],
    'imp_preview' => ['correduria_importacion.importar', ['POST']],
    'imp_commit' => ['correduria_importacion.importar', ['POST']],
    'imp_errors' => ['correduria_importacion.importar', ['POST', 'GET']],
    'imp_export' => ['correduria_importacion.exportar', ['POST', 'GET']],
] as $actionId => [$permission, $methods]) {
    $action = $actions[$actionId] ?? [];
    if (($action['view'] ?? '') !== 'correduria_importacion'
        || ($action['permission'] ?? '') !== $permission
        || ($action['methods'] ?? []) !== $methods) {
        $failures[] = "El manifiesto cambió vista, permiso o métodos de {$actionId}.";
    }
}

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "OK: Importación compone CoreChoice/CoreFilePond y acciones oficiales sin alterar payloads, rutas o permisos.\n";
