<?php

declare(strict_types=1);

$source = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/views/factura_form.php');
$action = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/actions/fac_save.php');
$failures = [];

$variants = [
    "ui_field_classes('text', 'sm')" => 6,
    "ui_field_classes('select', 'sm')" => 4,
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

$fields = [
    'invoice_type', 'client_id', 'policy_id', 'concept', 'subtotal', 'tax_rate',
    'issue_date', 'due_date', 'payment_method', 'notes',
];
foreach ($fields as $field) {
    if (!str_contains($source, 'name="' . $field . '"')) {
        $failures[] = "Falta el control name=\"{$field}\".";
    }
}

$errorKeys = [
    'client_id', 'policy_id', 'concept', 'subtotal', 'tax_rate',
    'issue_date', 'due_date', 'payment_method', 'notes',
];
foreach ($errorKeys as $key) {
    if (!str_contains($source, "isset(\$errors['{$key}']) ? ' cs-invalid' : ''")) {
        $failures[] = "El campo {$key} dejó de conservar cs-invalid ligado a su error.";
    }
}
if (substr_count($source, "? ' cs-invalid' : ''") !== count($errorKeys)) {
    $failures[] = 'Cambió la cantidad de marcadores de error inline del formulario.';
}

foreach ([
    'hx-post="<?php echo s($postUrl); ?>" hx-target="#main-content" hx-swap="innerHTML"',
    "\$postUrl = 'router.php?view=correduria_factura_form&action=fac_save'",
    "\$clientId = (int)(\$old['client_id'] ?? (\$fac['client_id'] ?? (\$_GET['client_id'] ?? 0)))",
    'if ($old !== null)',
    '<?php echo $clientId === (int)$c[\'id\'] ? \'selected\' : \'\'; ?>',
    'data-client="<?php echo (int)$p[\'client_id\']; ?>"',
    '<?php echo $match ? \'\' : \'hidden disabled\'; ?>',
    'inputmode="decimal" value="<?php echo s($num(\'subtotal\')); ?>"',
    '<?php echo s($v(\'issue_date\', date(\'Y-m-d\'))); ?>',
    "readonly data-fac-iva", "readonly data-fac-total",
    "class=\"peer sr-only\"", 'No migrar: radio sr-only; la tarjeta span es la superficie peer-checked visible.',
    "form.querySelector('[name=subtotal]')", "form.querySelector('[name=tax_rate]')",
    "form.querySelector('[data-fac-iva]')", "form.querySelector('[data-fac-total]')",
    "form.querySelector('[name=client_id]')", "form.querySelector('[name=policy_id]')",
    "o.getAttribute('data-client') === cli", 'polSel.disabled = !cli;',
    "hx-push-url=\"true\"", '<button type="submit" class="<?= htmlspecialchars(ui_button_classes(\'primary\', \'md\'), ENT_QUOTES) ?> inline-flex">',
    "<?php echo \$id > 0 ? 'Guardar cambios' : 'Emitir factura'; ?>",
] as $contract) {
    if (!str_contains($source, $contract)) {
        $failures[] = 'Factura cambió tipo/cliente/póliza, IVA/total, bindings o contrato HTMX: ' . $contract;
    }
}

foreach ([
    "\$_POST['client_id']", "\$_POST['policy_id']", "\$in('invoice_type')",
    "\$in('concept')", "cs_dec(\$_POST['subtotal'] ?? '')",
    "\$in('tax_rate')", "\$in('issue_date')", "\$in('due_date')",
    "\$in('payment_method')", "\$in('notes')",
    "['ok' => false, 'errors' => \$errors, 'old' => \$_POST",
] as $contract) {
    if (!str_contains($action, $contract)) {
        $failures[] = 'fac_save cambió el payload o la respuesta de validación: ' . $contract;
    }
}

if (str_contains($source, 'cs_input_cls')) {
    $failures[] = 'factura_form conserva el wrapper que fuerza controles distintos a variante text.';
}
if (str_contains($source, "ui_field_label_classes('md')") && str_contains($source, 'data-fac-total')) {
    $failures[] = 'El control readonly Total factura aún usa clases de etiqueta como piel.';
}

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "OK: Factura usa variantes UI por control y conserva cálculos, filtro de pólizas, payload y HTMX.\n";
