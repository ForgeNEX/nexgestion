<?php

declare(strict_types=1);

$source = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/views/siniestro_detalle.php');
$actions = [
    'sin_gestion_add' => (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/actions/sin_gestion_add.php'),
    'sin_status' => (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/actions/sin_status.php'),
    'sin_adjuster' => (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/actions/sin_adjuster.php'),
];
$failures = [];

$variants = [
    "ui_field_classes('select', 'sm')" => 1,
    "ui_field_classes('select', 'sm', 'auto')" => 1,
    "ui_field_classes('text', 'sm')" => 6,
    "ui_field_classes('text', 'sm', 'auto')" => 1,
    "ui_field_classes('textarea', 'sm')" => 3,
    "ui_button_classes('secondary', 'sm')" => 1,
    "ui_button_classes('primary', 'sm')" => 1,
    "ui_button_classes('danger', 'sm')" => 1,
    "ui_button_classes('primary', 'md')" => 1,
    "ui_button_classes('secondary', 'md')" => 1,
];
foreach ($variants as $primitive => $expectedCount) {
    $actualCount = substr_count($source, $primitive);
    if ($actualCount !== $expectedCount) {
        $failures[] = "{$primitive} aparece {$actualCount} veces; se esperaban {$expectedCount}.";
    }
}

$controls = [
    'action_type', 'date', 'description', 'status', 'note', 'resolution_notes',
    'settled_amount', 'adjuster_name', 'adjuster_phone', 'adjuster_assigned_at',
    'adjuster_company', 'report',
];
foreach ($controls as $name) {
    if (!str_contains($source, 'name="' . $name . '"')) {
        $failures[] = "Falta el control name=\"{$name}\".";
    }
}

$errorKeys = [
    'description', 'status', 'note', 'resolution_notes', 'settled_amount',
    'adjuster_name', 'adjuster_phone', 'adjuster_assigned_at', 'adjuster_company', 'report',
];
foreach ($errorKeys as $key) {
    if (!str_contains($source, "isset(\$errors['{$key}']) ? ' cs-invalid' : ''")) {
        $failures[] = "El campo {$key} dejó de conservar cs-invalid ligado a su error.";
    }
}

foreach ([
    'hx-post="<?php echo s($selfUrl(\'sin_gestion_add\')); ?>" hx-target="#main-content" hx-swap="innerHTML"',
    'hx-post="<?php echo s($selfUrl(\'sin_status\')); ?>" hx-target="#main-content" hx-swap="innerHTML"',
    'hx-post="<?php echo s($selfUrl(\'sin_adjuster\')); ?>" hx-target="#main-content" hx-swap="innerHTML"',
    'x-data="{ st:', 'x-model="st"', "x-show=\"st === 'resuelto' || st === 'denegado'\"",
    "x-show=\"st === 'resuelto'\"", 'inputmode="decimal"', 'title="Fecha de la gestión (vacío = hoy)"',
    'method="POST" action="router.php?view=correduria_siniestros&action=sin_report" target="_blank"',
    "ui_button_classes('secondary', 'sm')",
    "ui_button_classes('danger', 'sm')",
    "onclick=\"csSinDelDet(' . \$id",
    'csConfirm(', 'csPost(',
] as $contract) {
    if (!str_contains($source, $contract)) {
        $failures[] = 'La vista cambió destino, comportamiento Alpine o acciones del encabezado: ' . $contract;
    }
}

$actionContracts = [
    'sin_gestion_add' => [
        "\$_POST['id']", "\$_POST['action_type']", "\$_POST['description']", "\$_POST['date']",
        "'old' => \$_POST", "'errors' =>",
    ],
    'sin_status' => [
        "\$_POST['id']", "\$_POST['status']", "\$_POST['note']", "\$_POST['resolution_notes']",
        "\$_POST['settled_amount']", "'old' => \$_POST", "'errors' =>",
    ],
    'sin_adjuster' => [
        "\$_POST['id']", "\$in('adjuster_name')", "\$in('adjuster_phone')",
        "\$in('adjuster_assigned_at')", "\$in('adjuster_company')", "\$in('report')",
        "'old' => \$_POST", "'errors' =>",
    ],
];
foreach ($actionContracts as $actionName => $contracts) {
    foreach ($contracts as $contract) {
        if (!str_contains($actions[$actionName], $contract)) {
            $failures[] = "La acción {$actionName} cambió el payload o su respuesta old/errors: {$contract}";
        }
    }
}

if (str_contains($source, 'cs_input_cls')) {
    $failures[] = 'La vista conserva cs_input_cls(), que fuerza select y textarea a variante text.';
}

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "OK: Siniestro detalle usa variantes UI por control y conserva errores, Alpine, acciones y HTMX.\n";
