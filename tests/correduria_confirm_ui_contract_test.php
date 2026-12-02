<?php

declare(strict_types=1);

$source = (string) file_get_contents(__DIR__ . '/../modules/correduria_seguros/includes/ui.php');
$failures = [];
$expect = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) $failures[] = $message;
};

foreach ([
    "'cancel' => ui_button_classes('secondary', 'sm')",
    "'primary' => ui_button_classes('primary', 'sm')",
    "'danger' => ui_button_classes('danger', 'sm')",
    "'__CS_CONFIRM_BUTTON_CLASSES__'",
    'JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT',
    "opts.danger === false ? confirmButtonClasses.primary : confirmButtonClasses.danger",
    "confirmButtonClasses.cancel",
    "opts.okLabel || 'Sí, continuar'",
    "ov.querySelector('[data-cs-cancel]').onclick = function () { ov.remove(); }",
    "if (e.target === ov) ov.remove();",
    "ov.querySelector('[data-cs-ok]').onclick = function () { ov.remove(); onOk(); }",
    "window.CoreSelect.mount(ov)",
    "ov.querySelector('select[data-core-select]')",
] as $contract) {
    $expect(str_contains($source, $contract), "csConfirm pierde el contrato esperado: {$contract}");
}

$expect(!str_contains($source, "'bg-indigo-600 hover:bg-indigo-500'"), 'El modo no destructivo no conserva un color inline paralelo a las variantes core.');
$expect(!str_contains($source, "'bg-red-600 hover:bg-red-500'"), 'El modo destructivo no conserva un color inline paralelo a ui_button_classes().');

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "OK: csConfirm serializa las variantes oficiales y conserva opciones/callbacks.\n";
