<?php

declare(strict_types=1);

$source = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/views/siniestro_form.php');
$action = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/actions/sin_save.php');
$failures = [];

$variants = [
    "ui_field_classes('select', 'sm')" => 2,
    "ui_field_classes('text', 'sm')" => 4,
    "ui_field_classes('textarea', 'sm')" => 1,
    "ui_button_classes('secondary', 'md')" => 1,
    "ui_button_classes('primary', 'md')" => 1,
];
foreach ($variants as $primitive => $expectedCount) {
    $actualCount = substr_count($source, $primitive);
    if ($actualCount !== $expectedCount) {
        $failures[] = "{$primitive} aparece {$actualCount} veces; se esperaban {$expectedCount}.";
    }
}

$errors = ['policy_id', 'company_claim_number', 'incident_date', 'location', 'description', 'estimated_amount', 'priority'];
foreach ($errors as $key) {
    if (!str_contains($source, "isset(\$errors['{$key}']) ? ' cs-invalid' : ''")) {
        $failures[] = "El campo {$key} dejó de conservar su marcador cs-invalid.";
    }
    if ($key !== 'priority' && !str_contains($source, "cs_field_error(\$errors, '{$key}')")) {
        $failures[] = "El campo {$key} dejó de mostrar el error inline.";
    }
}

foreach ([
    'hx-post="<?php echo s(\'router.php?view=correduria_siniestro_form&action=sin_save\' . ($id ? \'&id=\' . $id : \'\')); ?>"',
    'hx-target="#main-content" hx-swap="innerHTML"',
    'data-core-select data-core-select-engine="pines" data-core-select-search="true" data-core-select-placeholder="Buscar póliza"',
    'data-core-select data-core-select-engine="native"',
    'id="cs-sin-policy"', 'name="policy_id"', 'name="company_claim_number"',
    'name="incident_date" id="cs-sin-incident"', 'name="location"',
    'name="description" rows="4"', 'name="estimated_amount"', 'name="priority"',
    'max="<?php echo $hoy; ?>"', 'inputmode="decimal"', 'placeholder="1.234,56"',
    'if (e.target.id === \'cs-sin-policy\') csSinSyncPolicy(e.target);',
    'date.min = start;', 'date.max = (end && end < today) ? end : today;',
    'class="<?php echo s(ui_button_classes(\'secondary\', \'md\')); ?> inline-flex">Cancelar</a>',
    '<button type="submit" class="<?php echo s(ui_button_classes(\'primary\', \'md\')); ?> inline-flex">',
] as $contract) {
    if (!str_contains($source, $contract)) {
        $failures[] = 'La vista cambió una primitiva, binding, validación o contrato HTMX: ' . $contract;
    }
}

foreach ([
    "\$_POST['id']", "\$_POST['policy_id']", "\$in('incident_date')", "\$in('description')",
    "\$in('location')", "\$in('priority')", "\$_POST['estimated_amount']",
    "\$in('company_claim_number')", "'old' => \$_POST", "'errors' => \$errors",
    'HX-Redirect: router.php?view=correduria_siniestro_detalle',
] as $contract) {
    if (!str_contains($action, $contract)) {
        $failures[] = 'sin_save cambió payload, validación, repoblado o respuesta HTMX: ' . $contract;
    }
}

if (str_contains($source, 'cs_input_cls')) {
    $failures[] = 'siniestro_form conserva cs_input_cls(), que aplica variante text también a select/textarea.';
}

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "OK: Siniestro usa primitivas UI/CoreSelect y conserva validación, payload, vigencia y HTMX.\n";
