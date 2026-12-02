<?php

declare(strict_types=1);

$source = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/views/siniestros.php');
$coreHelpers = (string)file_get_contents(__DIR__ . '/../helpers.php');
$filterHelper = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/includes/mod_siniestros.php');
$bulkAction = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/actions/sin_bulk.php');
$exportAction = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/actions/sin_export.php');
$manifest = json_decode((string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/manifest.json'), true);
$failures = [];

$kpiStart = strpos($source, '$coreKpis = [');
$kpiEnd = strpos($source, '<?php echo cs_chips($chips', $kpiStart === false ? 0 : $kpiStart);
$kpiBlock = $kpiStart !== false && $kpiEnd !== false ? substr($source, $kpiStart, $kpiEnd - $kpiStart) : '';
$kpiContracts = [
    'siniestros_abiertos' => ["'label' => 'Abiertos'", "(string)\$kAbiertos", "'tone' => 'neutral'", "'st' => 'abiertos'"],
    'siniestros_tramitacion' => ["'label' => 'En tramitación'", "(string)\$kTram", "'tone' => 'neutral'", "'st' => 'en_tramitacion'"],
    'siniestros_pendientes_doc_peritacion' => ["'label' => 'Pend. doc/peritación'", "(string)\$kPend", "'tone' => 'warning'", "'st' => 'pendientes'"],
    'siniestros_resueltos_mes' => ["'label' => 'Resueltos este mes'", "(string)\$kResMes", "'tone' => 'success'", "'st' => 'resuelto'"],
    'siniestros_importe_reclamado_abierto' => ["'label' => 'Reclamado abierto'", 'cs_money($kImporte)', "'tone' => 'neutral'", "'st' => 'abiertos'"],
];
foreach ($kpiContracts as $id => $fields) {
    if (!str_contains($kpiBlock, "'id' => '{$id}'")) {
        $failures[] = "Falta la identidad estable CoreKpiCard {$id}.";
    }
    foreach ($fields as $field) {
        if (!str_contains($kpiBlock, $field)) {
            $failures[] = "{$id} perdió su dato, tono o filtro: {$field}";
        }
    }
}
if ($kpiBlock === ''
    || substr_count($kpiBlock, "'target' => '#cs-sin-region'") !== 5
    || substr_count($kpiBlock, "'swap' => 'outerHTML'") !== 5
    || substr_count($kpiBlock, "'href' => \$fallbackUrlFn(") !== 5
    || !str_contains($source, "array_unique([...\$remove, 'partial'])")
    || !str_contains($source, "include __DIR__ . '/../../../views/partials/core_kpi_card.php'")
    || str_contains($source, 'cs_kpis(')) {
    $failures[] = 'Siniestros debe usar CoreKpiCard y conservar los cinco destinos HTMX con fallback completo.';
}

foreach ([
    "ui_field_classes('select', 'sm', 'auto')" => 6,
    "ui_field_classes('choice')" => 2,
    "ui_button_classes('secondary', 'sm')" => 1,
] as $primitive => $expectedCount) {
    $actualCount = substr_count($source, $primitive);
    if ($actualCount !== $expectedCount) {
        $failures[] = "{$primitive} aparece {$actualCount} veces; se esperaban {$expectedCount}.";
    }
}

foreach ([
    "\$daysTone = !\$isOpen ? 'neutral'",
    "\$dias > 30 ? 'danger'",
    "\$dias > 15 ? 'warning' : 'success'",
    "ui_badge_skin_classes(\$daysTone, 'soft')",
    "max(0, (int)\$x['dias_abierto'])",
    "\$x['report_date'] !== null",
] as $contract) {
    if (!str_contains($source, $contract)) {
        $failures[] = 'El indicador de días de siniestro alteró umbrales/datos o no delega su piel al core: ' . $contract;
    }
}
if (!str_contains($coreHelpers, 'function ui_badge_skin_classes(')) {
    $failures[] = 'El indicador debe consumir el accesor oficial de color sin geometría.';
}

foreach ([
    'id="cs-sin-bulk-status" data-core-select', 'id="cs-sin-bulk-priority" data-core-select',
    'data-cs-check-all', 'class="<?= htmlspecialchars(ui_field_classes(\'choice\'), ENT_QUOTES) ?>"',
    'class="cs-row-check <?= htmlspecialchars(ui_field_classes(\'choice\'), ENT_QUOTES) ?>"',
    'name="st" data-core-select', 'name="tp" data-core-select', 'name="pr" data-core-select',
    'name="ag" data-core-select data-core-select-search="true"',
    'hx-get="<?php echo s(cs_url(\'siniestros\', [\'partial\' => \'table\'])); ?>"',
    'hx-target="#cs-sin-region" hx-swap="outerHTML"',
    "window.CoreSelect.setValue(e.target, '');",
    "csPost('router.php?view=correduria_siniestros&action=sin_bulk', { op: 'status', status: v, ids: csSelectedIds() }",
    "csPost('router.php?view=correduria_siniestros&action=sin_bulk', { op: 'priority', priority: v, ids: csSelectedIds() }",
    "f.action = 'router.php?view=correduria_siniestros&action=sin_export';",
] as $contract) {
    if (!str_contains($source, $contract)) {
        $failures[] = 'Siniestros cambió filtros, CoreSelect, selección o contratos HTMX/bulk: ' . $contract;
    }
}

foreach (["\$src['st']", "\$src['tp']", "\$src['pr']", "\$src['ag']", "cs_role() === 'agente'"] as $contract) {
    if (!str_contains($filterHelper, $contract)) {
        $failures[] = 'cs_sin_filters cambió filtro o ámbito por agente: ' . $contract;
    }
}
foreach (["['correduria_siniestros.bulk']", "\$_POST['op']", "\$_POST['ids']", "\$_POST['status']", "\$_POST['priority']", "cs_require('bulk')"] as $contract) {
    if (!str_contains($bulkAction, $contract)) {
        $failures[] = 'sin_bulk cambió permiso, payload u operaciones: ' . $contract;
    }
}
foreach (["['correduria_siniestros.exportar']", "\$_POST + \$_GET", "\$src['ids']", "\$src['format']", 'cs_sin_filters($src)'] as $contract) {
    if (!str_contains($exportAction, $contract)) {
        $failures[] = 'sin_export cambió filtros, selección o formato: ' . $contract;
    }
}

$permissions = [];
foreach (($manifest['views'] ?? []) as $view) {
    if (($view['id'] ?? '') === 'correduria_siniestros') $permissions = $view['permissions'] ?? [];
}
if (!in_array('ver', $permissions, true) || !in_array('bulk', $permissions, true)) {
    $failures[] = 'El manifiesto dejó de declarar ver/bulk para Siniestros.';
}

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "OK: Siniestros usa primitivas/CoreSelect y conserva filtros, selección, permisos y exportación.\n";
