<?php

declare(strict_types=1);

$source = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/views/poliza_form.php');
$action = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/actions/pol_save.php');
$failures = [];

$variants = [
    "ui_field_classes('select', 'sm')" => 8,
    "ui_field_classes('text', 'sm')" => 12,
    "ui_field_classes('text', 'sm', 'block', 'mono')" => 1,
    "ui_field_classes('choice')" => 1,
    "ui_field_classes('textarea', 'sm')" => 1,
];
foreach ($variants as $primitive => $expectedCount) {
    $actualCount = substr_count($source, $primitive);
    if ($actualCount !== $expectedCount) {
        $failures[] = "{$primitive} aparece {$actualCount} veces; se esperaban {$expectedCount}.";
    }
}

foreach ([
    "ui_button_classes('secondary', 'md')" => '<a href="<?php echo s($backUrl); ?>" hx-get="<?php echo s($backUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"',
    "ui_button_classes('primary', 'md')" => '<button type="submit" class="<?= htmlspecialchars(ui_button_classes(\'primary\', \'md\'), ENT_QUOTES) ?> inline-flex">',
] as $primitive => $element) {
    if (substr_count($source, $primitive) !== 1) {
        $failures[] = "{$primitive} debe usarse exactamente una vez en el control esperado.";
    }
    if ($primitive === "ui_button_classes('secondary', 'md')" && !str_contains($source, $element . "\n         class=\"<?= htmlspecialchars({$primitive}, ENT_QUOTES) ?> inline-flex\"")) {
        $failures[] = "{$primitive} perdió su elemento/contrato de navegación o submit.";
    }
}

if (!str_contains($source, '<button type="submit" class="<?= htmlspecialchars(ui_button_classes(\'primary\', \'md\'), ENT_QUOTES) ?> inline-flex">')) {
    $failures[] = 'El botón principal dejó de ser submit, perdió primary md o no compone inline-flex.';
}

if (substr_count($source, "? ' cs-invalid' : ''") !== 21) {
    $failures[] = 'Los 21 campos con validación no conservan el marcador cs-invalid por su misma clave de error.';
}

foreach ([
    'hx-post="<?php echo s($postUrl); ?>" hx-target="#main-content" hx-swap="innerHTML"',
    "'router.php?view=correduria_poliza_form&action=pol_save'",
    "<form class=\"cs-form cs-pol-form space-y-4\" x-data='csPolForm(",
    'name="client_id"', 'name="company_id"', 'name="agent_id"',
    'name="insurance_type" x-model="tipo"', 'name="policy_number" x-model="number" @blur="checkNumber()"',
    'name="start_date"', 'name="end_date"', 'name="status" x-model="status"',
    'name="cancel_reason"', 'name="premium_annual" inputmode="decimal" x-model="prima"',
    'name="payment_frequency" x-model="frecuencia"', 'readonly :value="cuota()"',
    'name="payment_method"', 'name="commission_rate" inputmode="decimal"',
    'name="renewal_alert_days" min="1" max="365"', 'name="insured_capital"', 'name="deductible"',
    'name="coverages[]" :value="c" x-model="covSel"', 'name="coverages_extra"',
    'name="insured_object"', 'name="beneficiary"', 'name="notes" rows="3"',
    "x-show=\"status === 'cancelada'\"", 'x-text="numMsg"',
    'if ($old !== null)',
    '<?php echo $id > 0 ? \'Guardar cambios\' : \'Crear póliza\'; ?>',
] as $contract) {
    if (!str_contains($source, $contract)) {
        $failures[] = 'Póliza cambió control, binding, repoblado o contrato HTMX: ' . $contract;
    }
}

foreach ([
    "\$_POST['client_id']", "\$_POST['company_id']", "\$in('policy_number')",
    "\$_POST['coverages']", "\$_POST['coverages_extra']", "\$in('notes')",
    "['ok' => false, 'errors' => \$errors, 'old' => \$_POST",
] as $contract) {
    if (!str_contains($action, $contract)) {
        $failures[] = 'pol_save cambió el payload o la respuesta de validación: ' . $contract;
    }
}

if (str_contains($source, 'cs_input_cls')) {
    $failures[] = 'poliza_form conserva el wrapper que fuerza todos los controles a variante text.';
}

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "OK: Póliza usa variantes UI por control y conserva errores, payload, Alpine y HTMX.\n";
