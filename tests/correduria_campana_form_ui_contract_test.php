<?php

declare(strict_types=1);

$source = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/views/campana_form.php');
$action = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/actions/cam_save.php');
$failures = [];

$variants = [
    "ui_field_classes('text', 'sm')" => 5,
    "ui_field_classes('select', 'sm')" => 1,
    "ui_field_classes('choice')" => 3,
    "ui_field_classes('textarea', 'sm', 'block', 'mono')" => 1,
    "ui_button_classes('secondary', 'sm')" => 2,
    "ui_button_classes('secondary', 'md')" => 1,
    "ui_button_classes('primary', 'md')" => 1,
    "ui_field_label_classes('md')" => 3,
];
foreach ($variants as $primitive => $expectedCount) {
    $actualCount = substr_count($source, $primitive);
    if ($actualCount !== $expectedCount) {
        $failures[] = "{$primitive} aparece {$actualCount} veces; se esperaban {$expectedCount}.";
    }
}

$fields = [
    'name', 'type', 'subject', 'segment_type', 'types[]', 'from', 'to',
    'companies[]', 'agents[]', 'statuses[]', 'client_ids[]', 'body',
    'send_mode', 'scheduled_at',
];
foreach ($fields as $field) {
    if (!str_contains($source, 'name="' . $field . '"')) {
        $failures[] = "Falta el control name=\"{$field}\".";
    }
}

$errorKeys = ['name', 'subject', 'segment_type', 'from', 'to', 'body', 'scheduled_at'];
foreach ($errorKeys as $key) {
    if (!str_contains($source, "isset(\$errors['{$key}']) ? ' cs-invalid' : ''")) {
        $failures[] = "El campo {$key} dejó de conservar cs-invalid ligado a su error.";
    }
}
if (substr_count($source, "? ' cs-invalid' : ''") !== count($errorKeys)) {
    $failures[] = 'Cambió la cantidad de marcadores de error inline del formulario.';
}

foreach ([
    'hx-post="<?php echo s(\'router.php?view=correduria_campana_form&action=cam_save\' . ($id ? \'&id=\' . $id : \'\')); ?>"',
    'hx-target="#main-content" hx-swap="innerHTML"',
    'x-data="{ tipo:', 'x-model="tipo"', 'x-model="seg"', 'x-model="mode"',
    '<?php echo $seg === $k ? \'selected\' : \'\'; ?>',
    'value="<?php echo s($segFrom); ?>"', 'value="<?php echo s($segTo); ?>"',
    'value="<?php echo s($schedVal); ?>"', 'class="peer sr-only"',
    'peer-checked:border-tertiary',
    'x-show="tipo === \'email\'"',
    'x-show="seg === \'por_tipo_poliza\'"', 'x-show="seg === \'por_vencimiento\'"',
    'x-show="seg === \'por_compania\'"', 'x-show="seg === \'por_agente\'"',
    'x-show="seg === \'por_estado_cliente\'"', 'x-show="seg === \'manual\'"',
    'x-show="mode === \'programar\'"',
    'onclick="csCamInsertVar(\'<?php echo s($vk); ?>\')"',
    'onclick="csCamPreview()"', 'new FormData(f)',
    'if ($old !== null)',
    "x-text=\"mode === 'ahora' ? 'Guardar y enviar ahora' : (mode === 'programar' ? 'Programar campaña' : 'Guardar borrador')\"",
    '<a href="<?php echo s($backUrl); ?>" hx-get="<?php echo s($backUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"',
    '<button type="submit" class="<?= htmlspecialchars(ui_button_classes(\'primary\', \'md\'), ENT_QUOTES) ?> inline-flex">',
] as $contract) {
    if (!str_contains($source, $contract)) {
        $failures[] = 'El formulario cambió su binding, selección, error, acción o contrato HTMX: ' . $contract;
    }
}

foreach ([
    "\$in('name')", "\$in('type')", "\$in('subject')", "\$in('body')",
    "\$in('segment_type')", "\$_POST['types']", "\$in('from')", "\$in('to')",
    "\$_POST['companies']", "\$_POST['agents']", "\$_POST['statuses']",
    "\$_POST['client_ids']", "\$in('send_mode')", "\$in('scheduled_at')",
    "['ok' => false, 'errors' => \$errors, 'old' => \$_POST",
] as $contract) {
    if (!str_contains($action, $contract)) {
        $failures[] = 'cam_save cambió el payload o la respuesta de validación: ' . $contract;
    }
}

if (substr_count($source, 'No migrar:') !== 4) {
    $failures[] = 'Las cuatro elecciones sr-only de canal, tipos, estados y modo deben quedar documentadas como estado sin caja.';
}
if (str_contains($source, 'cs_input_cls')) {
    $failures[] = 'campana_form conserva el wrapper que fuerza controles distintos a variante text.';
}

if (preg_match('/\b(?:text|bg|border)-(?:slate|indigo|red|yellow|blue|purple|emerald|orange)-\d{2,3}(?:\/\d+)?\b/', $source)) {
    $failures[] = 'campana_form conserva colores físicos en vez de tokens Theme V2 o roles semánticos.';
}
foreach ([
    'data-ds-accent="danger" data-ds-accent-role="text"',
    'data-ds-tone="warning"',
    'data-ds-accent="warning" data-ds-accent-role="link"',
    'data-ds-tone="info"',
    'data-ds-accent="info" data-ds-accent-role="value"',
    'class="text-tertiary font-semibold"',
    'class="text-secondary">(sin asunto)</span>',
] as $themeContract) {
    if (!str_contains($source, $themeContract)) {
        $failures[] = 'Falta la semántica Theme V2 requerida para estados, contador o preview: ' . $themeContract;
    }
}

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "OK: Campañas usa variantes UI por control y conserva segmentación, errores, payload, Alpine y HTMX.\n";
