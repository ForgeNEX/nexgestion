<?php

declare(strict_types=1);

$source = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/views/facturacion.php');
$filters = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/includes/mod_facturacion.php');
$export = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/actions/fac_export.php');
$statusAction = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/actions/fac_status.php');
$manifest = json_decode((string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/manifest.json'), true);
$failures = [];

$kpiStart = strpos($source, '$coreKpis = [');
$kpiEnd = strpos($source, '<?php echo cs_chips($chips', $kpiStart === false ? 0 : $kpiStart);
$kpiBlock = $kpiStart !== false && $kpiEnd !== false ? substr($source, $kpiStart, $kpiEnd - $kpiStart) : '';
$kpiContracts = [
    'facturacion_mes' => ["'label' => 'Facturado este mes'", 'cs_money($kFactMes)', "'tone' => 'neutral'", "'pm' => \$mes"],
    'facturacion_pendiente_cobro' => ["'label' => 'Pendiente de cobro'", 'cs_money($kPend)', "'tone' => 'warning'", "'st' => 'pendientes'"],
    'facturacion_vencidas' => ["'label' => 'Vencidas'", 'cs_money($kVencImp)', "'tone' => 'danger'", "\$kVencN . ' factura(s) impagadas'"],
    'facturacion_cobrado_mes' => ["'label' => 'Cobrado este mes'", 'cs_money($kCobrado)', "'tone' => 'success'", "'pm' => \$mes"],
    'facturacion_fraccionadas' => ["'label' => 'Fraccionadas activas'", "(string)\$kFracc", "'tone' => 'neutral'", "'hint' => 'incluidas en pendientes'"],
];
foreach ($kpiContracts as $id => $fields) {
    if (!str_contains($kpiBlock, "'id' => '{$id}'")) {
        $failures[] = "Falta la identidad estable CoreKpiCard {$id}.";
    }
    foreach ($fields as $field) {
        if (!str_contains($kpiBlock, $field)) {
            $failures[] = "{$id} perdió dato, tono o contexto: {$field}";
        }
    }
}
if ($kpiBlock === ''
    || substr_count($kpiBlock, "'target' => '#cs-fac-region'") !== 5
    || substr_count($kpiBlock, "'swap' => 'outerHTML'") !== 5
    || substr_count($kpiBlock, "'href' => \$fallbackUrlFn(") !== 5
    || !str_contains($source, "array_unique([...\$remove, 'partial'])")
    || !str_contains($source, "include __DIR__ . '/../../../views/partials/core_kpi_card.php'")
    || str_contains($source, 'cs_kpis(')) {
    $failures[] = 'Facturación debe usar CoreKpiCard con los cinco filtros, target, swap y fallback preservados.';
}

foreach ([
    "ui_field_classes('text', 'sm')" => 2,
    "ui_field_classes('text', 'sm', 'auto')" => 1,
    "ui_field_classes('select', 'sm', 'auto')" => 3,
    "ui_field_classes('select', 'sm')" => 1,
] as $primitive => $expectedCount) {
    $actualCount = substr_count($source, $primitive);
    if ($actualCount !== $expectedCount) {
        $failures[] = "{$primitive} aparece {$actualCount} veces; se esperaban {$expectedCount}.";
    }
}

foreach ([
    'name="q"', 'name="st" data-core-select', 'name="tp" data-core-select',
    'name="met" data-core-select', 'name="pm"',
    'name="payment_method" data-core-select data-core-select-engine="native"', 'name="paid_at"',
    'hx-target="#cs-fac-region" hx-swap="outerHTML"',
    "hx-trigger=\"submit, change, input changed delay:350ms from:find input[name=q]\"",
    "{ id: m.querySelector('[name=id]').value, status: 'pagada', payment_method: method, paid_at: paidAt }",
] as $contract) {
    if (!str_contains($source, $contract)) {
        $failures[] = 'Facturación cambió un filtro, CoreSelect, payload o contrato HTMX: ' . $contract;
    }
}

foreach (["\$src['q']", "\$src['st']", "\$src['tp']", "\$src['met']", "\$src['pm']", "cs_role() === 'agente'"] as $contract) {
    if (!str_contains($filters, $contract)) {
        $failures[] = 'cs_fac_filters cambió un parámetro o el ámbito por agente: ' . $contract;
    }
}
foreach (["cs_fac_filters(\$src)", 'cs_export_period($src)', "date(f.issue_date) >= ?", "date(f.issue_date) <= ?"] as $contract) {
    if (!str_contains($export, $contract)) {
        $failures[] = 'fac_export dejó de aplicar filtros o periodo sobre emisión: ' . $contract;
    }
}
foreach (["['correduria_facturacion.editar']", "\$_POST['payment_method']", "\$_POST['paid_at']", "\$_POST['status']", "cs_require('editar')", "cs_can('anular')"] as $contract) {
    if (!str_contains($statusAction, $contract)) {
        $failures[] = 'fac_status cambió método, permiso o validación: ' . $contract;
    }
}

$permissions = [];
foreach (($manifest['views'] ?? []) as $view) {
    if (($view['id'] ?? '') === 'correduria_facturacion') $permissions = $view['permissions'] ?? [];
}
if (!in_array('ver', $permissions, true) || !in_array('editar', $permissions, true)
    || !in_array('exportar', $permissions, true)) {
    $failures[] = 'El manifiesto dejó de exponer permisos de lectura, edición y exportación.';
}

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "OK: Facturación usa primitivas/CoreSelect y conserva filtros, emisión, cobro y permisos.\n";
