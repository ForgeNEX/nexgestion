<?php

declare(strict_types=1);

$GLOBALS['exportMenuFieldCalls'] = [];
$GLOBALS['exportMenuButtonCalls'] = [];

function s(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function ui_field_classes(string $variant = 'text', string $size = 'md', string $width = 'block', string $family = 'body'): string
{
    $GLOBALS['exportMenuFieldCalls'][] = [$variant, $size, $width, $family];
    return 'ui-field-fixture-' . $variant . '-' . $size;
}

function ui_button_classes(string $variant = 'secondary', string $size = 'md', bool $iconOnly = false): string
{
    $GLOBALS['exportMenuButtonCalls'][] = [$variant, $size, $iconOnly];
    return 'ui-button-fixture-' . $variant . '-' . $size;
}

function cs_date_es(?string $date): string
{
    return $date ?? '—';
}

$exportSource = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/includes/export.php');
preg_match('/function cs_export_period\([\s\S]*?\n\}/', $exportSource, $periodFunction);
preg_match('/function cs_export_menu\([\s\S]*?\n\}/', $exportSource, $menuFunction);
if (empty($periodFunction[0]) || empty($menuFunction[0])) {
    fwrite(STDERR, "No se pudieron extraer cs_export_period/cs_export_menu para el contrato.\n");
    exit(1);
}
eval($periodFunction[0] . "\n" . $menuFunction[0]);

$html = cs_export_menu('router.php?view=correduria_clientes&action=cli_export', [
    'q' => 'ACME', 'tp' => ['auto', 'hogar'],
]);
$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) $failures[] = $message;
};

foreach ([
    'method="POST"', 'action="router.php?view=correduria_clientes&amp;action=cli_export"',
    'target="_blank"', 'name="q" value="ACME"', 'name="tp[]" value="auto"', 'name="tp[]" value="hogar"',
    'name="period" data-core-select data-core-select-engine="native"',
    'name="month"', 'value="' . date('Y-m') . '"', 'name="year"', 'min="2000" max="2100"',
    'data-exp-range', 'name="from"', 'name="to"',
    'value="all"', 'value="month"', 'value="year"', 'value="range"',
    'onchange="this.form.querySelector', 'data-exp-month', 'data-exp-year',
    'name="format" value="csv"', 'name="format" value="xls"', 'name="format" value="pdf"',
    'ui-field-fixture-select-sm', 'ui-field-fixture-text-sm',
    'ui-button-fixture-secondary-sm', 'ui-button-fixture-primary-sm',
] as $contract) {
    $assert(str_contains($html, $contract), 'Falta en el menú de exportación: ' . $contract);
}

$assert(count($GLOBALS['exportMenuFieldCalls']) === 5, 'Los cinco campos visibles pasan por la primitive UI.');
$assert(count(array_filter($GLOBALS['exportMenuFieldCalls'], static fn(array $call): bool => $call[0] === 'select')) === 1,
    'El periodo usa la variante select.');
$assert(count(array_filter($GLOBALS['exportMenuFieldCalls'], static fn(array $call): bool => $call[0] === 'text')) === 4,
    'Mes, año y fechas usan la variante text.');
$assert(count($GLOBALS['exportMenuButtonCalls']) === 4, 'El trigger y las tres opciones de formato usan primitivas de botón.');

foreach ([
    [['period' => 'month', 'month' => '2026-04'], ['2026-04-01', '2026-04-30']],
    [['period' => 'year', 'year' => '2025'], ['2025-01-01', '2025-12-31']],
    [['period' => 'range', 'from' => '2026-02-01', 'to' => '2026-02-20'], ['2026-02-01', '2026-02-20']],
    [['period' => 'all'], [null, null]],
] as [$input, $expected]) {
    [$from, $to] = cs_export_period($input);
    $assert([$from, $to] === $expected, 'cs_export_period cambió su contrato para ' . ($input['period'] ?? 'all') . '.');
}

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "OK: menú compartido conserva POST/filtros/periodos/formatos y usa primitivas UI/CoreSelect.\n";
