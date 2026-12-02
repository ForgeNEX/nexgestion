<?php

declare(strict_types=1);

$view = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/views/clientes.php');
$action = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/actions/cli_bulk.php');
$manifest = json_decode((string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/manifest.json'), true);
$failures = [];

foreach ([
    "ui_field_classes('select', 'sm', 'auto')" => 7,
    "ui_field_classes('choice')" => 2,
    "ui_button_classes('secondary', 'sm')" => 1,
] as $primitive => $expected) {
    $actual = substr_count($view, $primitive);
    if ($actual !== $expected) $failures[] = "{$primitive} aparece {$actual}; esperado {$expected}.";
}

foreach ([
    'id="cs-cli-bulk-status" data-core-select data-core-select-engine="native"',
    'id="cs-cli-bulk-agent" data-core-select data-core-select-engine="native"',
    'data-cs-check-all class=',
    'class="cs-row-check <?= htmlspecialchars(ui_field_classes(\'choice\'), ENT_QUOTES) ?>"',
    "window.CoreSelect.setValue(e.target, '')",
    "{ op: 'status', status: v, ids: csSelectedIds() }",
    "{ op: 'assign', agent_id: v, ids: csSelectedIds() }",
    "hx-target=\"#cs-cli-region\" hx-swap=\"outerHTML\"",
 ] as $contract) {
    if (!str_contains($view, $contract)) $failures[] = 'La lista cambió CoreSelect, selección, payload o HTMX: ' . $contract;
}

foreach (["['correduria_clientes.bulk']", "cs_require('bulk')", "\$_POST['ids']", "\$_POST['status']", "\$_POST['agent_id']"] as $contract) {
    if (!str_contains($action, $contract)) $failures[] = 'cli_bulk cambió permiso/validación de ' . $contract;
}
$bulkManifest = null;
foreach (($manifest['actions'] ?? []) as $entry) {
    if (($entry['id'] ?? '') === 'cli_bulk') $bulkManifest = $entry;
}
if (($bulkManifest['permission'] ?? '') !== 'correduria_clientes.bulk' || ($bulkManifest['methods'] ?? []) !== ['POST']) {
    $failures[] = 'El manifiesto cambió método o permiso de cli_bulk.';
}

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "OK: Clientes usa primitivas/CoreSelect en la selección masiva y conserva cli_bulk, permisos y HTMX.\n";
