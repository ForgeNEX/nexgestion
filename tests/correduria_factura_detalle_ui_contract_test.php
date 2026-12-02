<?php

declare(strict_types=1);

$source = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/views/factura_detalle.php');
$status = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/actions/fac_status.php');
$installments = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/actions/fac_installments.php');
$installmentPay = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/actions/fac_installment_pay.php');
$manifest = json_decode((string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/manifest.json'), true);
$failures = [];

foreach ([
    "ui_field_classes('select', 'sm')" => 2,
    "ui_field_classes('text', 'sm')" => 2,
    "ui_button_classes('primary', 'md')" => 2,
    "ui_button_classes('danger', 'md')" => 1,
    "ui_button_classes('primary', 'sm')" => 2,
    "ui_button_classes('secondary', 'sm')" => 3,
    "ui_button_classes('secondary', 'md')" => 2,
] as $primitive => $expectedCount) {
    $actualCount = substr_count($source, $primitive);
    if ($actualCount !== $expectedCount) $failures[] = "{$primitive}: {$actualCount}; esperado {$expectedCount}.";
}

// The modal backdrop is a deliberately dark overlay, not a page-surface token.
$paletteSource = str_replace('bg-slate-900/50', '', $source);
foreach ([
    'border-slate-', 'bg-slate-', 'text-slate-', 'bg-white', 'border-indigo-', 'bg-indigo-',
    'text-indigo-', 'border-red-', 'bg-red-', 'text-red-', 'border-blue-', 'bg-blue-',
    'text-blue-', 'border-emerald-', 'text-emerald-', 'text-orange-',
] as $legacySkin) {
    if (str_contains($paletteSource, $legacySkin)) $failures[] = "La piel de la ficha debe usar tokens Theme V2, no {$legacySkin}.";
}

foreach ([
    'data-ds-tone="danger"', 'data-ds-tone="info"', 'data-ds-tone="success"', 'data-ds-tone="neutral"',
    'data-ds-accent="success" data-ds-accent-role="text"',
    'data-ds-accent="warning" data-ds-accent-role="text"',
    'data-ds-accent="danger" data-ds-accent-role="text"',
] as $themeContract) {
    if (!str_contains($source, $themeContract)) $failures[] = "La ficha no delega el tono al tema: {$themeContract}.";
}
if (substr_count($source, "ui_button_classes('primary', 'sm')") < 2) {
    $failures[] = 'Cobrar un plazo y confirmar el pago deben consumir el botón primario del core.';
}

foreach ([
    'name="n_plazos" data-core-select data-core-select-engine="native"',
    'name="first_due"',
    'name="payment_method" data-core-select data-core-select-engine="native"',
    'name="paid_at"',
    "action=fac_status",
    "action=fac_installments",
    "action=fac_installment_pay",
    "{ id: facId(), status: 'pagada', payment_method: method, paid_at: paidAt }",
    '{ id: facId(), n_plazos: n, first_due: first }',
    "cs_require('ver')",
 ] as $contract) {
    if (!str_contains($source, $contract)) $failures[] = 'La ficha cambió markup, payload o navegación: ' . $contract;
}

foreach ([
    [$status, "['correduria_facturacion.editar']", "cs_can('anular')", "\$_POST['payment_method']", "\$_POST['paid_at']", "\$_POST['motivo']"],
    [$installments, "['correduria_facturacion.editar']", "\$_POST['n_plazos']", "\$_POST['first_due']"],
    [$installmentPay, "['correduria_facturacion.editar']", "\$_POST['paid_at']", "cs_fac_sync_installments"],
 ] as $actionContracts) {
    $action = array_shift($actionContracts);
    $contracts = $actionContracts;
    foreach ($contracts as $contract) {
        if (!str_contains($action, $contract)) $failures[] = 'Una acción perdió permiso/validación: ' . $contract;
    }
}

foreach (($manifest['actions'] ?? []) as $action) {
    if (in_array($action['id'] ?? '', ['fac_status', 'fac_installments', 'fac_installment_pay'], true)
        && (($action['permission'] ?? '') !== 'correduria_facturacion.editar' || ($action['methods'] ?? []) !== ['POST'])) {
        $failures[] = 'El manifiesto cambió método o permiso de ' . ($action['id'] ?? 'acción');
    }
}

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "OK: Ficha de factura usa primitivas/CoreSelect y conserva cobro, fraccionamiento, anulación y permisos.\n";
