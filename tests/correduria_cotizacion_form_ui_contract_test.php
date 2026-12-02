<?php

declare(strict_types=1);

$source = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/views/cotizacion_form.php');
$action = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/actions/cot_save.php');
$failures = [];

$variants = [
    "ui_field_classes('text', 'sm')" => 11,
    "ui_field_classes('select', 'sm')" => 4,
    "ui_field_classes('textarea', 'sm')" => 1,
    "ui_button_classes('secondary', 'sm', true)" => 2,
    "ui_button_classes('secondary', 'sm')" => 1,
    "ui_button_classes('danger', 'sm', true)" => 1,
    "ui_button_classes('secondary', 'md')" => 1,
    "ui_button_classes('primary', 'md')" => 1,
];
foreach ($variants as $primitive => $expectedCount) {
    $actualCount = substr_count($source, $primitive);
    if ($actualCount !== $expectedCount) {
        $failures[] = "{$primitive} aparece {$actualCount} veces; se esperaban {$expectedCount}.";
    }
}

$errorKeys = [
    'client_id', 'insurance_type', 'risk_description', 'insured_object',
    'insured_capital', 'valid_until', 'agent_id', 'notes',
];
foreach ($errorKeys as $key) {
    if (!str_contains($source, "isset(\$errors['{$key}']) ? ' cs-invalid' : ''")) {
        $failures[] = "El campo {$key} dejó de conservar su marcador cs-invalid.";
    }
}

foreach ([
    'hx-post="<?php echo s(\'router.php?view=correduria_cotizacion_form&action=cot_save\' . ($id ? \'&id=\' . $id : \'\')); ?>"',
    'hx-target="#main-content" hx-swap="innerHTML"',
    "x-data='csCotForm(<?php echo \$initJson; ?>)'",
    'id="cs-cot-client" name="client_id" x-model="clientId" @change="syncClientSelection($event.target)"',
    'data-core-select data-core-select-engine="pines" data-core-select-search="true"',
    '<option value="<?php echo $clientId; ?>" selected><?php echo s($clientLabel); ?></option>',
    '@click="clearClient()"',
    'name="prospect_id"', 'name="renewal_policy_id"', 'name="insurance_type"',
    'name="risk_description"', 'name="insured_object"', 'name="insured_capital"',
    'name="valid_until"', 'name="agent_id"', 'name="notes"',
    ":name=\"'opt[' + i + '][company_id]'\"",
    ":name=\"'opt[' + i + '][premium_annual]'\"",
    ":name=\"'opt[' + i + '][coverages]'\"",
    ":name=\"'opt[' + i + '][deductible]'\"",
    ":name=\"'opt[' + i + '][exclusions]'\"",
    ":name=\"'opt[' + i + '][notes]'\"",
    'name="opt_recommended" :value="i" x-model="recommended" class="sr-only"',
    'No migrar: radio sr-only; Alpine refleja la opción recomendada en la etiqueta visible.',
    'type="text" :value="monthly(o)" readonly',
    "ui_button_classes('secondary', 'md'), ENT_QUOTES) ?> inline-flex\">Cancelar</a>",
    '<button type="submit" class="<?= htmlspecialchars(ui_button_classes(\'primary\', \'md\'), ENT_QUOTES) ?> inline-flex">',
    "<?php echo \$id > 0 ? 'Guardar cambios' : 'Crear cotización'; ?>",
] as $contract) {
    if (!str_contains($source, $contract)) {
        $failures[] = 'La vista cambió un control, estado Alpine, acción o contrato HTMX: ' . $contract;
    }
}

foreach ([
    "event.target.matches('[data-core-select-pines-search]')",
    "fetch('router.php?view=correduria_clientes&action=cli_search&q=' + encodeURIComponent(term)",
    'window.CoreSelect.setOptions(select, this.clientSelectOptions(results), this.clientId);',
    'sequence !== self.clientSearchSequence',
    "this.clientSearchSequence++",
    "this.options.push({ company_id: '', product_name: '', premium_annual: '', coverages: '', exclusions: '', deductible: '', notes: '' })",
    'if (this.options.length <= 1) return;', 'this.options.splice(i, 1);',
    "var raw = String(o.premium_annual || '').replace(/\\./g, '').replace(',', '.')",
    "return (n / 12).toFixed(2).replace('.', ',') + ' €';",
] as $contract) {
    if (!str_contains($source, $contract)) {
        $failures[] = 'Cambió el buscador de cliente, repetidor o cálculo de prima mensual: ' . $contract;
    }
}

foreach ([
    "\$_POST['client_id']", "\$_POST['prospect_id']", "\$_POST['renewal_policy_id']",
    "\$in('insurance_type')", "\$in('risk_description')", "\$in('valid_until')",
    "\$_POST['agent_id']", "\$_POST['opt']", "\$_POST['opt_recommended']",
    "'old' => \$_POST", "'errors' => \$errors", 'HX-Redirect',
] as $contract) {
    if (!str_contains($action, $contract)) {
        $failures[] = 'cot_save cambió payload, validación o respuesta HTMX: ' . $contract;
    }
}

if (str_contains($source, 'cs_input_cls')) {
    $failures[] = 'cotizacion_form conserva cs_input_cls(), que fuerza select y textarea a variante text.';
}

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "OK: Cotización usa primitivas CoreSelect/UI y conserva cliente, repetidor, cálculos, payload y HTMX.\n";
