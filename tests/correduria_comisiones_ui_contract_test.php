<?php

declare(strict_types=1);

$source = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/views/comisiones.php');
$failures = [];

$kpiStart = strpos($source, '$coreKpis = [');
$kpiEnd = strpos($source, '<?php echo cs_chips($chips', $kpiStart === false ? 0 : $kpiStart);
$kpiBlock = $kpiStart !== false && $kpiEnd !== false ? substr($source, $kpiStart, $kpiEnd - $kpiStart) : '';
$kpiContracts = [
    'comisiones_total' => ["'label' => 'Total comisiones'", "cs_money(\$k['total'])", "'tone' => 'neutral'", "'hint' => (int)\$k['n'] . ' liquidaciones · ' . s(\$periodLabel)"],
    'comisiones_pendientes' => ["'label' => 'Pendientes'", "cs_money(\$k['pend'])", "'tone' => 'warning'", "'hint' => (int)\$k['npend'] . ' por liquidar'"],
    'comisiones_pagadas' => ["'label' => 'Pagadas'", "cs_money(\$k['pag'])", "'tone' => 'success'", "'hint' => (int)\$k['npag'] . ' liquidadas'"],
    'comisiones_polizas' => ["'label' => 'Pólizas'", "(string)(int)\$k['npol']", "'tone' => 'neutral'"],
    'comisiones_porcentaje_medio' => ["'label' => '% medio'", "\$k['medio'] !== null ? cs_pct(\$k['medio']) : '—'", "'tone' => 'neutral'"],
];
foreach ($kpiContracts as $id => $fields) {
    if (!str_contains($kpiBlock, "'id' => '{$id}'")) {
        $failures[] = "Falta la identidad CoreKpiCard {$id}.";
    }
    foreach ($fields as $field) {
        if (!str_contains($kpiBlock, $field)) {
            $failures[] = "{$id} perdió dato, periodo o contexto: {$field}";
        }
    }
}
if ($kpiBlock === ''
    || substr_count($kpiBlock, "'target' => '#cs-com-region'") !== 3
    || substr_count($kpiBlock, "'swap' => 'outerHTML'") !== 3
    || substr_count($kpiBlock, "'href' => \$fallbackUrlFn(") !== 3
    || !str_contains($source, "'pm' => \$pm], array_values(array_unique([...\$remove, 'partial']))")
    || !str_contains($source, "include __DIR__ . '/../../../views/partials/core_kpi_card.php'")
    || str_contains($source, 'cs_kpis(')) {
    $failures[] = 'Comisiones debe usar CoreKpiCard preservando periodo, filtros, target/swap y fallback.';
}

$variants = [
    "ui_field_classes('choice', 'sm', 'auto')" => 3,
    "ui_field_classes('text', 'sm', 'auto')" => 1,
    "ui_field_classes('select', 'sm', 'auto')" => 4,
    "ui_field_classes('text', 'sm')" => 8,
    "ui_field_classes('select', 'sm')" => 5,
    "ui_button_classes('primary', 'sm')" => 4,
    "ui_button_classes('secondary', 'sm')" => 4,
    "ui_button_classes('ghost', 'sm', true)" => 4,
    "ui_button_classes('danger', 'sm', true)" => 1,
];
foreach ($variants as $primitive => $expectedCount) {
    $actualCount = substr_count($source, $primitive);
    if ($actualCount !== $expectedCount) {
        $failures[] = "{$primitive} aparece {$actualCount} veces; se esperaban {$expectedCount}.";
    }
}

foreach ([
    'data-cs-check-all class="<?= htmlspecialchars(ui_field_classes(\'choice\', \'sm\', \'auto\'), ENT_QUOTES) ?>"',
    'class="cs-row-check <?= htmlspecialchars(ui_field_classes(\'choice\', \'sm\', \'auto\'), ENT_QUOTES) ?>" value="<?php echo $rid; ?>"',
    'type="month" name="pm" value="<?php echo s($pm); ?>" title="Vacío = todos los periodos"',
    'hx-target="#cs-com-region" hx-swap="outerHTML"',
    'hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"',
    'name="commission_amount"',
    '<div class="w-32">',
    'name="commission_rate"',
    '<div class="w-24">',
    'name="status"',
    '<div class="w-36">',
    'name="notes"',
    '<div class="flex-1 min-w-[180px]">',
    'x-model="stype"',
    'x-model="t.min_premium"',
    'x-model="t.max_premium"',
    'x-model="t.rate"',
    'name="tiers_json" :value="JSON.stringify(tiers)"',
    'name="is_active" value="0"',
    'type="checkbox" name="is_active" value="1"',
    'onclick="csComSaveRow(<?php echo $rid; ?>)"',
    'onclick="csComMarkPaid(<?php echo $rid; ?>,',
    'onclick="csComEditToggle(<?php echo $rid; ?>)"',
    'action=com_save&tab=liquidaciones',
    'action=com_structure_save&tab=estructuras',
    'action=com_liquidacion_pdf&agent_id=<?php echo $gid; ?>',
    'target="_blank"',
    'hx-push-url="true"',
    'cs_badge(cs_commission_statuses(), $r[\'status\'])',
    'cs_badge(cs_structure_types(), $sr[\'structure_type\'])',
    'bg-neutral text-primary rounded-lg',
    'bg-secondary/20',
    'hover:bg-tertiary/5 transition-colors',
    'data-ds-accent="primary" data-ds-accent-role="link"',
] as $contract) {
    if (!str_contains($source, $contract)) {
        $failures[] = 'Comisiones cambió primitive, binding, acción o navegación: ' . $contract;
    }
}

if (str_contains($source, 'cs_input_cls') || str_contains($source, 'ui_field_label_classes(\'md\')')) {
    $failures[] = 'Comisiones conserva el alias de campo o usa clases de etiqueta en un control.';
}

if (preg_match('/(?:bg|text|border|divide|ring|hover:text|hover:bg)-(?:slate|gray|indigo|blue|sky|emerald|green|amber|orange|red|rose|yellow|purple)-/', $source)) {
    $failures[] = 'Comisiones reintrodujo una clase de paleta física en vez de tokens Theme V2.';
}

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "OK: Comisiones usa variantes UI correctas y conserva filtros, Alpine, acciones y navegación.\n";
