<?php

declare(strict_types=1);

$source = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/views/ticket_detalle.php');
$actions = [
    'tik_reply' => (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/actions/tik_reply.php'),
    'tik_status' => (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/actions/tik_status.php'),
    'tik_assign' => (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/actions/tik_assign.php'),
    'tik_link' => (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/actions/tik_link.php'),
];
$manifest = json_decode((string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/manifest.json'), true);
$coreHelpers = (string)file_get_contents(__DIR__ . '/../helpers.php');
$failures = [];

$variants = [
    "ui_field_classes('textarea', 'sm')" => 2,
    "ui_field_classes('select', 'sm')" => 2,
    "ui_field_classes('text', 'sm')" => 1,
    "ui_field_classes('select', 'sm', 'auto')" => 2,
    "ui_field_classes('choice')" => 1,
    "ui_button_classes('primary', 'sm')" => 1,
    "ui_button_classes('primary', 'md')" => 1,
    "ui_button_classes('secondary', 'md')" => 1,
    "ui_button_classes('secondary', 'sm')" => 2,
];
foreach ($variants as $primitive => $expectedCount) {
    $actualCount = substr_count($source, $primitive);
    if ($actualCount !== $expectedCount) {
        $failures[] = "{$primitive} aparece {$actualCount} veces; se esperaban {$expectedCount}.";
    }
}

foreach (['message', 'status', 'note', 'resolution_notes', 'agent_id'] as $key) {
    if (!str_contains($source, "isset(\$errors['{$key}']) ? ' cs-invalid' : ''")) {
        $failures[] = "El campo {$key} dejó de conservar cs-invalid.";
    }
}

foreach ([
    "hx-post=\"<?php echo s(\$selfUrl('tik_reply')); ?>\" hx-target=\"#main-content\" hx-swap=\"innerHTML\"",
    "hx-post=\"<?php echo s(\$selfUrl('tik_status')); ?>\" hx-target=\"#main-content\" hx-swap=\"innerHTML\"",
    "hx-post=\"<?php echo s(\$selfUrl('tik_assign')); ?>\" hx-target=\"#main-content\" hx-swap=\"innerHTML\"",
    'name="message" rows="3"', 'name="is_internal" value="0"', 'name="is_internal" value="1"',
    'name="status" data-core-select x-model="st"', "x-data=\"{ st: '<?php echo s((string)(\$old['status'] ?? '')); ?>' }\"",
    'name="note"', 'name="resolution_notes" rows="2"',
    'name="agent_id" data-core-select data-core-select-engine="pines" data-core-select-search="true"',
    'id="cs-tik-link-pol" data-core-select data-core-select-engine="pines"',
    'id="cs-tik-link-sin" data-core-select data-core-select-engine="pines"',
    "csTikLink('policy', document.getElementById('cs-tik-link-pol').value)",
    "csTikLink('siniestro', document.getElementById('cs-tik-link-sin').value)",
    "{ id: id, op: 'link', kind: kind, target_id: targetId }",
    "{ id: id, op: 'unlink', kind: kind }",
] as $contract) {
    if (!str_contains($source, $contract)) {
        $failures[] = 'La vista cambió Alpine, CoreSelect, un campo o un destino HTMX: ' . $contract;
    }
}

$actionContracts = [
    'tik_reply' => ["['correduria_tickets.editar']", "\$_POST['id']", "\$_POST['message']", "\$_POST['is_internal']", "'old' => \$_POST"],
    'tik_status' => ["['correduria_tickets.editar']", "\$_POST['status']", "\$_POST['note']", "\$_POST['resolution_notes']", 'cs_tik_transitions()', "'old' => \$_POST"],
    'tik_assign' => ["['correduria_tickets.editar']", "\$_POST['agent_id']", "'old' => \$_POST"],
    'tik_link' => ["['correduria_ticket_detalle.editar']", "\$_POST['op']", "\$_POST['kind']", "\$_POST['target_id']", "(int)\$target['client_id'] !== (int)\$tik['client_id']"],
];
foreach ($actionContracts as $name => $contracts) {
    foreach ($contracts as $contract) {
        if (!str_contains($actions[$name], $contract)) {
            $failures[] = "La acción {$name} cambió su método, permiso, validación o payload: {$contract}";
        }
    }
}

$viewPermissions = [];
foreach (($manifest['views'] ?? []) as $view) {
    if (($view['id'] ?? '') === 'correduria_ticket_detalle') $viewPermissions = $view['permissions'] ?? [];
}
if (!in_array('editar', $viewPermissions, true)) {
    $failures[] = 'El manifiesto dejó de exponer editar para ticket_detalle.';
}

if (str_contains($source, 'cs_input_cls')) {
    $failures[] = 'ticket_detalle conserva cs_input_cls(), que fuerza text a todos los tipos de control.';
}
if (!str_contains($source, "ui_badge_skin_classes('neutral', 'soft')")
    || !str_contains($source, '>Asegurado</span>')
    || !str_contains($coreHelpers, 'function ui_badge_skin_classes(')) {
    $failures[] = 'La identidad de autor Asegurado usa piel neutral oficial y conserva su etiqueta/icono.';
}

if (preg_match('/(?:bg|text|border|divide|ring|hover:text|hover:bg)-(?:slate|gray|indigo|blue|sky|emerald|green|amber|orange|red|rose|yellow|purple)-/', $source)) {
    $failures[] = 'ticket_detalle reintrodujo una clase de paleta física en vez de tokens Theme V2.';
}
if (str_contains($source, 'data-ds-accent-role="icon"')) {
    $failures[] = 'Los iconos inline no deben usar el rol icon, que Theme V2 reserva para baldosas de icono.';
}
foreach ([
    "data-ds-accent=\"<?php echo \$frHours <= \$sla ? 'success' : 'danger'; ?>\"",
    "data-ds-accent=\"<?php echo \$isOpen ? 'warning' : 'neutral'; ?>\"",
    "if (\$isInternal) { \$wrap = 'justify-end'; \$bubbleTone = 'warning'; }",
    "elseif (\$isClient) { \$wrap = 'justify-start'; \$bubbleTone = 'neutral'; }",
    "else { \$wrap = 'justify-end'; \$bubbleTone = 'info'; }",
    'data-ds-tone="<?php echo $bubbleTone; ?>"',
    'data-ds-tone="success"',
    'data-ds-accent="danger" data-ds-accent-role="text" class="line-through"',
    'data-ds-accent="success" data-ds-accent-role="text" class="font-medium"',
] as $semanticContract) {
    if (!str_contains($source, $semanticContract)) {
        $failures[] = 'Se perdió el tono semántico de un estado de ticket: ' . $semanticContract;
    }
}

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "OK: Ticket detalle adopta primitivas/CoreSelect y conserva Alpine, validación, acciones y HTMX.\n";
