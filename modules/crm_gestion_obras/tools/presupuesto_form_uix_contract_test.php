<?php

declare(strict_types=1);

/** Focused source contract for the budget wizard's core UI primitives. */

$source = (string) file_get_contents(__DIR__ . '/../views/presupuesto_form.php');
$failures = [];

if (preg_match('/\b(?:bg|text|border)-(?:slate|gray|indigo|violet|rose|emerald|sky|teal|amber|red)-(?:\d{2,3})(?:\/\d{1,3})?\b/', $source)) {
    $failures[] = 'La vista conserva colores físicos fuera de los tokens y acentos semánticos.';
}

foreach ([
    "ui_button_classes('secondary', 'sm')",
    "ui_button_classes('primary', 'sm')",
    "ui_badge_classes('neutral', 'soft', 'xs')",
    "ui_field_classes('text', 'sm', 'auto')",
    "ui_selectable_classes('toggle')",
    'data-ds-tone="special"',
    'data-ds-accent="danger" data-ds-accent-role="text"',
    'fuenteTone: function (f)',
    "proveedor: 'info'",
    "rrhh: 'special'",
    "historial: 'success'",
    "banco: 'warning'",
    "manual: 'neutral'",
    'data-ds-component="badge" data-ds-accent-role="badge"',
    'hx-target="#main-content" hx-swap="innerHTML"',
] as $contract) {
    if (!str_contains($source, $contract)) {
        $failures[] = 'Falta el contrato UIX: ' . $contract;
    }
}

if (str_contains($source, 'fuenteCls(')) {
    $failures[] = 'La insignia dinámica de fuente todavía emite clases de paleta desde Alpine.';
}

if ($failures !== []) {
    fwrite(STDERR, implode("\n", $failures) . "\n");
    exit(1);
}

fwrite(STDOUT, "crm_gestion_obras_presupuesto_form_uix_contract_test: OK\n");
