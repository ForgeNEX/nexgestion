<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$view = (string)file_get_contents($root . '/modules/correduria_seguros/views/ajustes.php');
$settingsSave = (string)file_get_contents($root . '/modules/correduria_seguros/actions/settings_save.php');
$moduleToggle = (string)file_get_contents($root . '/modules/correduria_seguros/actions/module_toggle.php');
$trashRestore = (string)file_get_contents($root . '/modules/correduria_seguros/actions/trash_restore.php');
$manifest = json_decode((string)file_get_contents($root . '/modules/correduria_seguros/manifest.json'), true);
$failures = [];

foreach ([
    "ui_field_classes('select', 'sm')",
    "ui_field_classes('text', 'sm')",
    'data-core-select data-core-select-engine="native"',
    'data-core-select-options-count="<?php echo count($demoAgents); ?>"',
    "ui_button_classes('primary', 'md')",
    "ui_button_classes('secondary', 'sm')",
    "ui_button_classes('secondary', 'sm', true)",
    "ui_button_classes('danger', 'sm')",
    "ui_button_classes('primary', 'sm')",
    "ui_selectable_classes('toggle')",
    "ui_selected_attribute((bool)\$active, 'pressed')",
    'aria-label="<?php echo $active ? \'Desactivar \' . s($m[\'name\']) : \'Activar \' . s($m[\'name\']); ?>"',
    "name=\"settings[<?php echo s(\$it['setting_key']); ?>]\"",
    'name="demo_role"',
    'name="demo_agent_id"',
    "new FormData(form)",
    "action=settings_save",
    "action=module_toggle",
    "action=trash_restore",
    "target: '#main-content', swap: 'innerHTML'",
] as $contract) {
    if (!str_contains($view, $contract)) $failures[] = 'Ajustes perdió un contrato de UI/interacción: ' . $contract;
}

preg_match_all('/<select\b[^>]*\bdata-core-select(?=[\s>])/i', $view, $mountedSelects);
preg_match_all('/<select\b/i', $view, $allSelects);
if (count($mountedSelects[0]) !== 3 || count($allSelects[0]) !== 3) {
    $failures[] = 'Los tres selects visibles de Ajustes deben montar CoreSelect exactamente una vez.';
}
if (substr_count($view, "ui_button_classes('primary', 'md')") !== 1
    || substr_count($view, "ui_button_classes('secondary', 'sm')") !== 1
    || substr_count($view, "ui_button_classes('secondary', 'sm', true)") !== 1
    || substr_count($view, "ui_button_classes('danger', 'sm')") !== 1
    || substr_count($view, "ui_button_classes('primary', 'sm')") !== 1) {
    $failures[] = 'Guardar, restaurar, eliminar y ejecutar jobs deben tener sus variantes oficiales.';
}

foreach ([
    [$settingsSave, "\$_POST['settings']", "\$_POST['demo_role']", "\$_POST['demo_agent_id']"],
    [$moduleToggle, "\$_POST['slug']", "\$_POST['is_active']"],
    [$trashRestore, "\$_POST['op']", "\$_POST['table']", "\$_POST['id']"],
] as $actionContracts) {
    $action = array_shift($actionContracts);
    foreach ($actionContracts as $contract) {
        if (!str_contains($action, $contract)) $failures[] = 'Una acción perdió un campo del payload: ' . $contract;
    }
}

$viewPermissions = [];
$actions = [];
foreach (($manifest['views'] ?? []) as $entry) {
    if (($entry['id'] ?? '') === 'correduria_ajustes') $viewPermissions = $entry['permissions'] ?? [];
}
foreach (($manifest['actions'] ?? []) as $entry) {
    if (in_array(($entry['id'] ?? ''), ['settings_save', 'module_toggle', 'trash_restore'], true)) {
        $actions[$entry['id']] = $entry;
    }
}
if (!in_array('ver', $viewPermissions, true) || !in_array('gestionar', $viewPermissions, true)) {
    $failures[] = 'La vista cambió sus permisos declarados.';
}
foreach (['settings_save', 'module_toggle', 'trash_restore'] as $actionId) {
    $action = $actions[$actionId] ?? [];
    if (($action['view'] ?? '') !== 'correduria_ajustes'
        || ($action['permission'] ?? '') !== 'correduria_ajustes.gestionar'
        || ($action['methods'] ?? []) !== ['POST']) {
        $failures[] = "El manifiesto cambió vista, permiso o método de {$actionId}.";
    }
}

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "OK: Ajustes compone CoreSelect y primitivas oficiales, conserva estado accesible, payloads, acciones y permisos.\n";
