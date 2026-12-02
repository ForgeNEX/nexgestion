<?php

declare(strict_types=1);

$source = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/views/tickets.php');
$filterHelper = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/includes/mod_tickets.php');
$saveAction = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/actions/tik_save.php');
$bulkAction = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/actions/tik_bulk.php');
$manifest = json_decode((string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/manifest.json'), true);
$failures = [];

$variants = [
    "ui_field_classes('select', 'sm', 'auto')" => 7,
    "ui_field_classes('select', 'sm')" => 7,
    "ui_field_classes('text', 'sm')" => 2,
    "ui_field_classes('textarea', 'sm')" => 1,
    "ui_field_classes('choice')" => 2,
    "ui_button_classes('primary', 'sm')" => 1,
    "ui_button_classes('primary', 'md')" => 1,
];
foreach ($variants as $primitive => $expectedCount) {
    $actualCount = substr_count($source, $primitive);
    if ($actualCount !== $expectedCount) {
        $failures[] = "{$primitive} aparece {$actualCount} veces; se esperaban {$expectedCount}.";
    }
}

if (substr_count($source, 'data-core-select') < 14) {
    $failures[] = 'No todos los selects de filtros, modal y acciones bulk montan CoreSelect.';
}

foreach ([
    'hx-target="#cs-tik-region" hx-swap="outerHTML"',
    'hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"',
    'id="cs-tik-new-form" onsubmit="return csTikNewSubmit(event)"',
    'name="client_id" id="cs-tik-new-cli" data-core-select data-core-select-engine="pines"',
    'name="title" required maxlength="180"', 'name="description" rows="3"',
    'name="category" data-core-select', 'name="priority" data-core-select',
    'name="origin" data-core-select', 'name="agent_id" data-core-select data-core-select-engine="pines"',
    'name="policy_id" id="cs-tik-new-pol" data-core-select data-core-select-engine="pines"',
    'name="siniestro_id" id="cs-tik-new-sin" data-core-select data-core-select-engine="pines"',
    'window.CoreSelect.reset(f);', 'window.CoreSelect.setOptions(sel, filtered, value);',
    'var ticketLinkOptionCatalog = {};', "clientId: option.getAttribute('data-cli') || ''",
    "window.CoreSelect.setValue(e.target, '');", 'new FormData(f)',
    "csPost(ACTION('tik_save'), new FormData(f)",
    "csPost(ACTION('tik_bulk'), { op: 'status', status: v, ids: csSelectedIds() }",
    "csPost(ACTION('tik_bulk'), { op: 'assign', agent_id: v, ids: csSelectedIds() }",
    "csPost(ACTION('tik_bulk'), { op: 'priority', priority: v, ids: csSelectedIds() }",
] as $contract) {
    if (!str_contains($source, $contract)) {
        $failures[] = 'tickets.php cambió un selector, filtro, reset o contrato de envío: ' . $contract;
    }
}

if (substr_count($source, "include __DIR__ . '/../../../views/partials/core_kpi_card.php'") !== 1
    || str_contains($source, 'cs_kpis(')) {
    $failures[] = 'Tickets debe componer CoreKpiCard y eliminar cs_kpis de la vista.';
}
foreach ([
    'tickets_abiertos', 'tickets_sin_asignar', 'tickets_pendientes_externos',
    'tickets_resueltos_semana', 'tickets_media_primera_respuesta',
] as $kpiId) {
    if (!str_contains($source, "'id' => '{$kpiId}'")) $failures[] = "Falta la identidad estable {$kpiId}.";
}
if (substr_count($source, "'target' => '#cs-tik-region', 'swap' => 'outerHTML'") !== 4) {
    $failures[] = 'Los cuatro drill-downs de Tickets deben conservar target/swap.';
}
if (!str_contains($source, "cs_setting_get('sla_first_response_hours', 4)")
    || !str_contains($source, "'hint' => 'SLA objetivo ' . number_format(\$sla, 0, ',', '.') . ' h'")) {
    $failures[] = 'La media de respuesta debe conservar el SLA configurable como hint.';
}
if (!str_contains($source, "!\$avgHasData ? 'neutral' : ((float)\$avgFirst <= \$sla ? 'success' : 'danger')")) {
    $failures[] = 'El tono de la media debe respetar el SLA y evitar semáforo sin muestra.';
}
if (substr_count($source, "array_unique([...\$remove, 'partial'])") < 1) {
    $failures[] = 'Los href fallback deben quitar partial y conservar el resto del query permitido.';
}

foreach ([
    'function cs_tik_filters(array $src): array', "\$src['q']", "\$src['cat']", "\$src['pr']",
    "\$src['ori']", "\$src['ag']", "\$src['cli']", "\$src['pol']", "\$src['sin']",
] as $contract) {
    if (!str_contains($filterHelper, $contract)) {
        $failures[] = 'cs_tik_filters cambió un parámetro de consulta: ' . $contract;
    }
}

foreach ([
    "['correduria_tickets.crear']", "\$_POST['client_id']", "\$in('title')", "\$in('description')",
    "\$in('category')", "\$in('priority')", "\$in('origin')", "\$_POST['agent_id']",
    "\$_POST['policy_id']", "\$_POST['siniestro_id']", "'old' => \$_POST", 'HX-Redirect:',
] as $contract) {
    if (!str_contains($saveAction, $contract)) {
        $failures[] = 'tik_save cambió permisos, payload, validación o respuesta: ' . $contract;
    }
}
foreach ([
    "['correduria_tickets.editar']", "\$_POST['op']", "\$_POST['ids']", "\$_POST['status']",
    "\$_POST['agent_id']", "\$_POST['priority']", "case 'status':", "case 'assign':", "case 'priority':",
] as $contract) {
    if (!str_contains($bulkAction, $contract)) {
        $failures[] = 'tik_bulk cambió permisos, operaciones o payload: ' . $contract;
    }
}

$viewPermissions = [];
foreach (($manifest['views'] ?? []) as $view) {
    if (($view['id'] ?? '') === 'correduria_tickets') $viewPermissions = $view['permissions'] ?? [];
}
if (!in_array('ver', $viewPermissions, true) || !in_array('crear', $viewPermissions, true)
    || !in_array('editar', $viewPermissions, true)) {
    $failures[] = 'El manifiesto dejó de declarar permisos ver/crear/editar para Tickets.';
}

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "OK: Tickets compone CoreKpiCard/CoreSelect y conserva SLA, filtros, alta, permisos, FormData y bulk.\n";
