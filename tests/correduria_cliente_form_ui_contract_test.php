<?php

declare(strict_types=1);

$source = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/views/cliente_form.php');
$action = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/actions/cli_save.php');
$failures = [];

$variants = [
    "ui_field_classes('text', 'sm')" => 13,
    "ui_field_classes('text', 'sm', 'auto')" => 1,
    "ui_field_classes('select', 'sm')" => 3,
    "ui_field_classes('textarea', 'sm')" => 1,
    "ui_field_classes('choice')" => 2,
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
    'first_name', 'last_name', 'company_name', 'nif', 'birth_date', 'occupation',
    'email', 'phone_mobile', 'phone_landline', 'address', 'postal_code', 'city',
    'province', 'agent_id', 'status', 'origin', 'notes',
];
foreach ($errorKeys as $key) {
    if (!str_contains($source, "isset(\$errors['{$key}']) ? ' cs-invalid' : ''")) {
        $failures[] = "El campo {$key} dejó de conservar cs-invalid ligado a su error.";
    }
}
if (substr_count($source, "? ' cs-invalid' : ''") !== count($errorKeys)) {
    $failures[] = 'Cambió la cantidad de marcadores de error inline del formulario.';
}

$fields = [
    'client_type', 'first_name', 'last_name', 'company_name', 'nif', 'birth_date',
    'occupation', 'email', 'phone_mobile', 'phone_landline', 'address',
    'postal_code', 'city', 'province', 'agent_id', 'status', 'origin', 'notes',
    'gdpr_consent', 'gdpr_consent_date', 'portal_access',
];
foreach ($fields as $field) {
    if (!str_contains($source, 'name="' . $field . '"')) {
        $failures[] = "Falta el control name=\"{$field}\".";
    }
}

foreach ([
    'hx-post="<?php echo s(\'router.php?view=correduria_cliente_form&action=cli_save\' . ($id ? \'&id=\' . $id : \'\')); ?>"',
    'hx-target="#main-content" hx-swap="innerHTML"',
    "x-data=\"{ tipo:",
    'x-model="tipo"',
    'x-if="tipo === \'particular\'"',
    'x-if="tipo === \'empresa\'"',
    'data-validate="nif"', 'data-validate="email"', 'data-validate="phone"',
    'class="peer sr-only"', 'peer-checked:border-indigo-400',
    '<input type="hidden" name="gdpr_consent" value="0">',
    '<input type="hidden" name="portal_access" value="0">',
    'x-model="gdpr"',
    '<?php echo (int)$v(\'agent_id\') === (int)$a[\'id\'] ? \'selected\' : \'\'; ?>',
    '<?php echo $v(\'status\', \'activo\') === $k ? \'selected\' : \'\'; ?>',
    '<?php echo $v(\'origin\', \'manual\') === $k ? \'selected\' : \'\'; ?>',
    'if ($old !== null)',
    '<a href="<?php echo s($backUrl); ?>" hx-get="<?php echo s($backUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"' . "\n         class=\"<?= htmlspecialchars(ui_button_classes('secondary', 'md'), ENT_QUOTES) ?> inline-flex\">Cancelar</a>",
    '<button type="submit" class="<?= htmlspecialchars(ui_button_classes(\'primary\', \'md\'), ENT_QUOTES) ?> inline-flex">',
    "<?php echo \$id > 0 ? 'Guardar cambios' : 'Crear asegurado'; ?>",
] as $contract) {
    if (!str_contains($source, $contract)) {
        $failures[] = 'El formulario cambió su binding, valor inicial, validación o semántica HTMX: ' . $contract;
    }
}

foreach ([
    "\$in('client_type')", "\$in('first_name')", "\$in('last_name')",
    "\$in('company_name')", "\$in('nif')", "\$in('email')",
    "\$in('phone_mobile')", "\$_POST['agent_id']", "\$_POST['gdpr_consent']",
    "\$in('gdpr_consent_date')", "\$_POST['portal_access']",
    "['ok' => false, 'errors' => \$errors, 'old' => \$_POST",
] as $contract) {
    if (!str_contains($action, $contract)) {
        $failures[] = 'cli_save cambió el payload o la respuesta de validación: ' . $contract;
    }
}

if (str_contains($source, 'cs_input_cls')) {
    $failures[] = 'cliente_form conserva el wrapper que fuerza todos los controles a variante text.';
}
if (!str_contains($source, 'No migrar: radio sr-only; el estado visible vive en el span peer-checked.')) {
    $failures[] = 'Falta documentar por qué el radio client_type queda fuera de ui_field_classes(choice).';
}

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "OK: Cliente usa variantes UI por control y conserva errores, payload, Alpine y HTMX.\n";
