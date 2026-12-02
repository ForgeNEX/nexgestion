<?php

declare(strict_types=1);

$view = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/views/companias.php');
$save = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/actions/cia_save.php');
$manifest = json_decode((string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/manifest.json'), true);
$failures = [];

foreach ([
    "ui_field_classes('text', 'sm')" => 10,
    "ui_field_classes('choice')" => 1,
    "ui_field_classes('select', 'sm', 'auto')" => 2,
    "ui_button_classes('primary', 'sm')" => 1,
    "ui_button_classes('primary', 'md')" => 1,
    "ui_selectable_classes('segment')" => 2,
    "ui_selectable_classes('chip')" => 1,
] as $primitive => $expected) {
    $actual = substr_count($view, $primitive);
    if ($actual !== $expected) $failures[] = "{$primitive} aparece {$actual}; esperado {$expected}.";
}

foreach ([
    'name="q"',
    'name="act" data-core-select data-core-select-engine="native"',
    'name="prod" data-core-select data-core-select-search="true"',
    "ui_selected_attribute(\$mode === 'cards', 'current')",
    "ui_selected_attribute(\$mode === 'table', 'current')",
    'form.products_arr || []).includes',
    'x-model="form.products_arr" class="peer sr-only"',
    'x-model="form.is_active" class="<?= htmlspecialchars(ui_field_classes(\'choice\'), ENT_QUOTES) ?>"',
    "action=cia_save",
    "['q' => \$q, 'act' => \$act, 'prod' => \$prod]",
 ] as $contract) {
    if (!str_contains($view, $contract)) $failures[] = 'Compañías cambió un control, filtro, estado o acción: ' . $contract;
}

foreach (["['correduria_companias.crear']", "cs_require(\$id > 0 ? 'editar' : 'crear')", "\$_POST['products']", "\$_POST['is_active']"] as $contract) {
    if (!str_contains($save, $contract)) $failures[] = 'cia_save cambió permiso o contrato: ' . $contract;
}

$viewPermissions = [];
$saveAction = null;
foreach (($manifest['views'] ?? []) as $entry) {
    if (($entry['id'] ?? '') === 'correduria_companias') $viewPermissions = $entry['permissions'] ?? [];
}
foreach (($manifest['actions'] ?? []) as $entry) {
    if (($entry['id'] ?? '') === 'cia_save') $saveAction = $entry;
}
foreach (['ver', 'crear', 'editar'] as $permission) {
    if (!in_array($permission, $viewPermissions, true)) $failures[] = "La vista perdió permiso {$permission}.";
}
if (($saveAction['permission'] ?? '') !== 'correduria_companias.crear' || ($saveAction['methods'] ?? []) !== ['POST']) {
    $failures[] = 'El manifiesto cambió método o permiso de cia_save.';
}

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "OK: Compañías adopta UIX/CoreSelect y mantiene filtros, selección y cia_save.\n";
