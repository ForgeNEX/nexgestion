<?php

declare(strict_types=1);

$source = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/views/polizas.php');
$ui = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/includes/ui.php');
$filterHelper = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/includes/mod_polizas.php');
$bulkAction = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/actions/pol_bulk.php');
$manifest = json_decode((string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/manifest.json'), true);
$failures = [];

$kpiStart = strpos($source, '$coreKpis = [');
$kpiEnd = strpos($source, '<?php echo cs_chips($chips', $kpiStart === false ? 0 : $kpiStart);
$kpiBlock = $kpiStart !== false && $kpiEnd !== false ? substr($source, $kpiStart, $kpiEnd - $kpiStart) : '';
$kpiContracts = [
    "'id' => 'polizas_activas'" => "'st' => ['activa']",
    "'id' => 'polizas_vencen_30_dias'" => "'tone' => 'warning'",
    "'id' => 'polizas_canceladas_mes'" => "'st' => ['cancelada']",
    "'id' => 'polizas_prima_total'" => "'value' => cs_money(\$kPrima)",
];
foreach ($kpiContracts as $identity => $metricContract) {
    if (!str_contains($kpiBlock, $identity) || !str_contains($kpiBlock, $metricContract)) {
        $failures[] = 'Pólizas perdió una métrica o su semántica CoreKpiCard: ' . $identity;
    }
}
if ($kpiBlock === ''
    || substr_count($kpiBlock, "'target' => '#cs-pol-region'") !== 3
    || substr_count($kpiBlock, "'swap' => 'outerHTML'") !== 3
    || !str_contains($source, "array_unique([...\$remove, 'partial'])")
    || !str_contains($source, "include __DIR__ . '/../../../views/partials/core_kpi_card.php'")
    || str_contains($source, 'cs_kpis(')) {
    $failures[] = 'Pólizas debe usar CoreKpiCard con los tres filtros HTMX, swap y fallback HTML.';
}

if (!str_contains($ui, "ui_badge_classes('neutral', 'soft', 'sm')")
    || !str_contains($ui, 'cs_type_icon($type)')
    || !str_contains($ui, 'cs_type_label($type)')) {
    $failures[] = 'El chip de tipo de seguro debe usar insignia neutral y conservar el icono/etiqueta del catálogo.';
}
if (!str_contains($source, 'cs_type_chip($p[\'insurance_type\'])')) {
    $failures[] = 'La vista de Pólizas debe seguir presentando el tipo de seguro con cs_type_chip.';
}

$variants = [
    "ui_field_classes('select', 'sm', 'auto')" => 7,
    "ui_field_classes('text', 'sm', 'auto')" => 2,
    "ui_field_classes('choice')" => 2,
];
foreach ($variants as $primitive => $expectedCount) {
    $actualCount = substr_count($source, $primitive);
    if ($actualCount !== $expectedCount) {
        $failures[] = "{$primitive} aparece {$actualCount} veces; se esperaban {$expectedCount}.";
    }
}

foreach ([
    'id="cs-pol-bulk-status" data-core-select',
    'id="cs-pol-bulk-agent" data-core-select data-core-select-engine="pines" data-core-select-search="true"',
    'name="tp[]" data-core-select', 'name="st[]" data-core-select',
    'name="cia" data-core-select data-core-select-search="true"',
    'name="ag" data-core-select data-core-select-search="true"', 'name="fr" data-core-select',
    'data-cs-check-all', 'class="<?= htmlspecialchars(ui_field_classes(\'choice\'), ENT_QUOTES) ?>"',
    'class="cs-row-check <?= htmlspecialchars(ui_field_classes(\'choice\'), ENT_QUOTES) ?>"',
    'name="vd"', 'name="vh"', 'hx-target="#cs-pol-region" hx-swap="outerHTML"',
    'hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"',
    "window.CoreSelect.setValue(e.target, '');",
    "csPost('router.php?view=correduria_polizas&action=pol_bulk', { op: 'status', status: v, ids: csSelectedIds() }",
    "csPost('router.php?view=correduria_polizas&action=pol_bulk', { op: 'assign', agent_id: v, ids: csSelectedIds() }",
] as $contract) {
    if (!str_contains($source, $contract)) {
        $failures[] = 'La vista cambió CoreSelect, filtros, selección, reset o HTMX: ' . $contract;
    }
}

foreach ([
    'function cs_pol_filters(array $src): array', "\$src['tp']", "\$src['st']", "\$src['cia']",
    "\$src['ag']", "\$src['vd']", "\$src['vh']", "\$src['fr']", "cs_role() === 'agente'",
] as $contract) {
    if (!str_contains($filterHelper, $contract)) {
        $failures[] = 'cs_pol_filters cambió el contrato de filtro/ámbito: ' . $contract;
    }
}

foreach ([
    "['correduria_polizas.bulk']", "cs_require('bulk')", "\$_POST['op']", "\$_POST['ids']",
    "\$_POST['status']", "\$_POST['agent_id']", "case 'status':", "case 'assign':", "case 'delete':",
    "cs_require('eliminar')",
] as $contract) {
    if (!str_contains($bulkAction, $contract)) {
        $failures[] = 'pol_bulk cambió los permisos, operaciones o payloads: ' . $contract;
    }
}

$bulkView = null;
foreach (($manifest['views'] ?? []) as $view) {
    if (($view['id'] ?? '') === 'correduria_polizas') $bulkView = $view;
}
if (!in_array('bulk', $bulkView['permissions'] ?? [], true)
    || !in_array('eliminar', $bulkView['permissions'] ?? [], true)) {
    $failures[] = 'El manifiesto dejó de declarar los permisos de selección masiva/eliminación.';
}

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "OK: Pólizas usa CoreSelect/CoreKpiCard y conserva filtros, permisos, selección y operaciones bulk.\n";
