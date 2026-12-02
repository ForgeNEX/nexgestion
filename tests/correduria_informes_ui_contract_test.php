<?php

declare(strict_types=1);

$source = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/views/informes.php');
$periodHelper = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/includes/mod_informes.php');
$exportAction = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/actions/rep_export.php');
$scheduleAction = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/actions/rep_schedule.php');
$manifest = json_decode((string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/manifest.json'), true);
$failures = [];

foreach ([
    "ui_field_classes('text', 'sm', 'auto')" => 2,
    "ui_field_classes('select', 'sm')" => 2,
    "ui_field_classes('text', 'sm')" => 1,
] as $primitive => $expectedCount) {
    $actualCount = substr_count($source, $primitive);
    if ($actualCount !== $expectedCount) {
        $failures[] = "{$primitive} aparece {$actualCount} veces; se esperaban {$expectedCount}.";
    }
}

if (substr_count($source, "include __DIR__ . '/../../../views/partials/core_kpi_card.php'") !== 1
    || str_contains($source, 'cs_kpis(')) {
    $failures[] = 'Informes debe componer CoreKpiCard para su grupo KPI dinámico.';
}
foreach ([
    'informe_cancelacion_vencimientos_perdidos',
    'informe_pipeline_forecast_ponderado',
    'informe_pipeline_tasa_cierre_historica',
    'informe_cumplimiento_clientes_sin_rgpd',
    'informe_cumplimiento_docs_caducan_30_dias',
] as $kpiId) {
    if (!str_contains($periodHelper, "'id' => '{$kpiId}'")) $failures[] = "Falta la identidad estable {$kpiId}.";
}
foreach (["'tone' => 'danger'", "'tone' => 'warning'", "'tone' => 'neutral'"] as $toneContract) {
    if (!str_contains($periodHelper, $toneContract)) $failures[] = 'Los informes deben declarar tonos semánticos en su productor KPI.';
}
if (substr_count($periodHelper, "'color' =>") !== 0) {
    $failures[] = 'Los KPI de Informes no deben conservar colores físicos del helper legado.';
}
foreach (["'label' => (string)(\$kpi['label'] ?? '')", "'value' => (string)(\$kpi['value'] ?? '')", "'tone' => (string)(\$kpi['tone'] ?? 'neutral')"] as $mappingContract) {
    if (!str_contains($source, $mappingContract)) $failures[] = 'La vista debe mapear de forma neutral los campos del KPI dinámico.';
}

foreach ([
    "hx-get=\"<?php echo s(cs_url('informes')); ?>\" hx-target=\"#main-content\" hx-swap=\"innerHTML\" hx-push-url=\"true\"",
    'name="from"', 'name="to"', 'name="rep" value="<?php echo s($repKey); ?>"',
    'name="periodo" value="<?php echo s($pk); ?>"', 'ui_selected_attribute($on, \'pressed\')',
    'ui_button_classes($on ? \'primary\' : \'secondary\', \'sm\')',
    'router.php?view=correduria_informes&action=rep_export',
    'router.php?view=correduria_informes&action=rep_schedule',
    'data-core-select data-core-select-engine="native"',
    'id="cs-sched-freq" data-core-select', 'id="cs-sched-format" data-core-select',
    'id="cs-sched-email" type="text"', 'window.CoreSelect.mount(wrap);',
    "rep: params.get('rep') || 'produccion_agente'", "periodo: params.get('periodo') || 'year'",
    "frequency: document.getElementById('cs-sched-freq').value",
    "recipients: document.getElementById('cs-sched-email').value",
    "format: document.getElementById('cs-sched-format').value",
] as $contract) {
    if (!str_contains($source, $contract)) {
        $failures[] = 'Informes cambió periodo, selector, permisos visuales o payload de programación/exportación: ' . $contract;
    }
}

foreach (["\$src['periodo']", "\$src['from']", "\$src['to']"] as $contract) {
    if (!str_contains($periodHelper, $contract)) {
        $failures[] = 'cs_report_period dejó de consumir el filtro: ' . $contract;
    }
}
foreach (["\$src['rep']", "\$src['format']", 'cs_report_period($src)', 'cs_report_build($pdo, $repKey, $from, $to, $src)'] as $contract) {
    if (!str_contains($exportAction, $contract)) {
        $failures[] = 'rep_export cambió el periodo, formato o informe enviado: ' . $contract;
    }
}
foreach (["\$_POST['rep']", "\$_POST['periodo']", "\$_POST['frequency']", "\$_POST['recipients']", "\$_POST['format']"] as $contract) {
    if (!str_contains($scheduleAction, $contract)) {
        $failures[] = 'rep_schedule cambió su payload: ' . $contract;
    }
}

$permissions = [];
foreach (($manifest['views'] ?? []) as $view) {
    if (($view['id'] ?? '') === 'correduria_informes') $permissions = $view['permissions'] ?? [];
}
if (!in_array('ver', $permissions, true) || !in_array('exportar', $permissions, true)) {
    $failures[] = 'El manifiesto dejó de exponer los permisos ver/exportar de Informes.';
}

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "OK: Informes compone CoreKpiCard dinámicas y conserva periodo, exportación, permisos y payload de programación.\n";
