<?php

declare(strict_types=1);

$moduleRoot = dirname(__DIR__);
$source = (string) file_get_contents($moduleRoot . '/views/presupuesto_form.php');
$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) $failures[] = $message;
};

$assert(str_contains($source, '$saveAction = (int)($initial[\'id\'] ?? 0) > 0 ? \'gobp_pre_save\' : \'gobp_pre_create\';')
    && str_contains($source, 'hx-post="router.php?view=gobp_presupuesto_form&action=<?= s($saveAction) ?>"')
    && str_contains($source, 'hx-target="#main-content"')
    && str_contains($source, 'hx-swap="innerHTML"'), 'Alta/edición usan acciones separadas y conservan destino y swap HTMX.');

$expectedFields = [
    'id', 'client_id', 'tipo_obra', 'origen', 'valido_hasta', 'plantilla_id',
    'superficie_m2', 'notas', 'gg_pct', 'bi_pct', 'indirectos_pct', 'margen_pct',
    'estado', 'estructura',
];
preg_match_all('/<input\b[^>]*\btype="hidden"[^>]*\bname="([^"]+)"/s', $source, $hiddenFields);
$actualFields = $hiddenFields[1] ?? [];
sort($expectedFields);
sort($actualFields);
$assert($actualFields === $expectedFields, 'Los campos ocultos conservan exactamente los nombres del payload.');

preg_match_all('/<(input|select|textarea)\b([^>]*)>/s', $source, $controls, PREG_SET_ORDER);
foreach ($controls as $control) {
    $attributes = $control[2];
    if (preg_match('/\btype="hidden"/', $attributes) === 1) continue;
    $assert(str_contains($attributes, 'ui_field_classes('), 'El control visible usa CoreForm/CoreSelect: <' . $control[1] . '>.');
}

$lines = explode("\n", $source);
foreach ($lines as $index => $line) {
    if (!str_contains($line, '<button')) continue;
    $markup = $line . ($lines[$index + 1] ?? '');
    $assert(str_contains($markup, 'ui_button_classes(') || str_contains($markup, 'calcButtonClass('), 'La acción usa CoreButton: ' . substr(trim($line), 0, 120));
}

$assert(str_contains($source, 'data-core-select-engine="pines" data-core-select-search="true"'), 'El catálogo de clientes usa CoreSelect buscable.');
$assert(substr_count($source, 'data-core-select-engine="native"') >= 4, 'Los enums y la unidad dinámica declaran CoreSelect nativo.');
$assert(str_contains($source, 'ui_selectable_classes(\'chip\')') && str_contains($source, ':aria-current="step === i+1 ? \'step\' : null"'), 'El asistente marca el paso actual mediante CoreSelectable y aria-current=step.');
foreach (["ui_button_classes('primary', 'md')", "ui_button_classes('secondary', 'md')", "ui_button_classes('ghost', 'md')"] as $class) {
    $assert(str_contains($source, $class), 'El teclado calcula sus variantes con CoreButton: ' . $class);
}

if ($failures !== []) {
    fwrite(STDERR, implode("\n", array_map(static fn (string $failure): string => '[FAIL] ' . $failure, $failures)) . "\n");
    exit(1);
}

fwrite(STDOUT, "gob_presupuestos_presupuesto_form_uix_contract_test: OK\n");
