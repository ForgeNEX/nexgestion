<?php

declare(strict_types=1);

$view = (string) file_get_contents(__DIR__ . '/../views/detalle.php');
$ui = (string) file_get_contents(__DIR__ . '/../includes/ui.php');
$failures = [];

$expect = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        $failures[] = $message;
    }
};

$expect(
    str_contains($ui, '@ui-field-adapter variants=text,select,textarea,choice variant-arg=3 variant-default=text'),
    'pj_input_cls debe declarar las variantes que realmente adapta.'
);
$expect(
    preg_match('/return ui_field_classes\(\$variant, \'sm\'\)/', $ui) === 1,
    'pj_input_cls debe reenviar su variante a la primitive Core.'
);
$expect(
    str_contains($ui, 'isset($errors[$key]) ? \' pj-invalid\' : \''),
    'pj_input_cls debe conservar el estado inválido de los controles.'
);
$expect(
    str_contains($ui, 'function pj_label(string $text, bool $required = false, ?string $for = null): string'),
    'pj_label debe permitir asociar cada label con el id de su control.'
);
$expect(
    str_contains($ui, 's($for)') && str_contains($ui, ' for="'),
    'pj_label debe escapar y emitir el atributo for cuando se proporciona.'
);

foreach ([
    "ui_field_classes('select', 'sm', 'auto')",
    "ui_field_classes('choice', 'sm', 'auto')",
    'data-pj-fase-select',
    'hx-target="#main-content"',
    "iniciativa_save",
    "hito_save",
    "doc_save",
    "riesgo_save",
    "revision_save",
    "revision_acta",
    "presupuesto_save",
    "horas_save",
    "nota_save",
    "ia_chat",
    "id=\"pj-ia-modal\"",
    "id=\"pj-detalle-root\"",
] as $required) {
    $expect(str_contains($view, $required), "Se perdió un contrato existente: {$required}.");
}

$hasPhysicalPalette = preg_match(
    '/\b(?:bg|text|border|divide|ring|outline|from|to|via)-(?:slate|gray|zinc|neutral|stone|red|rose|orange|amber|yellow|lime|green|emerald|teal|cyan|sky|blue|indigo|violet|purple|fuchsia)-\d{2,3}(?:\/\d{1,3})?\b/',
    $view
);
$expect($hasPhysicalPalette === 0, 'La vista aún contiene piel cromática física en vez de tokens/roles Theme V2.');

if ($failures !== []) {
    fwrite(STDERR, implode("\n", array_map(static fn(string $failure): string => '[FAIL] ' . $failure, $failures)) . "\n");
    exit(1);
}

fwrite(STDOUT, "proyectos_detalle_uix_contract_test: OK\n");
