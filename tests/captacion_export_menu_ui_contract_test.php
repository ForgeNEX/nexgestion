<?php

declare(strict_types=1);

$GLOBALS['captacionExportFieldCalls'] = [];
$GLOBALS['captacionExportButtonCalls'] = [];

function s(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function cv_now(string $format = 'Y-m-d H:i:s'): string
{
    return match ($format) {
        'Y-m' => '2026-09',
        'Y' => '2026',
        default => '2026-09-25 00:00:00',
    };
}

function ui_field_classes(string $variant = 'text', string $size = 'md', string $width = 'block', string $family = 'body'): string
{
    $GLOBALS['captacionExportFieldCalls'][] = [$variant, $size, $width, $family];
    return 'ui-field-fixture-' . $variant . '-' . $size;
}

function ui_button_classes(string $variant = 'secondary', string $size = 'md', bool $iconOnly = false): string
{
    $GLOBALS['captacionExportButtonCalls'][] = [$variant, $size, $iconOnly];
    return 'ui-button-fixture-' . $variant . '-' . $size;
}

$source = (string)file_get_contents(__DIR__ . '/../modules/captacion_vehiculos/includes/export.php');
preg_match('/function cv_export_menu\([\s\S]*?\n\}/', $source, $menuFunction);
if (empty($menuFunction[0])) {
    fwrite(STDERR, "No se pudo extraer cv_export_menu para el contrato.\n");
    exit(1);
}
eval($menuFunction[0]);

$html = cv_export_menu('router.php?view=capt_panel&action=captacion_export', [
    'q' => 'ACME', 'estado' => ['nuevo', 'interesado'],
]);
$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) $failures[] = $message;
};

foreach ([
    'method="POST"',
    'action="router.php?view=capt_panel&amp;action=captacion_export"',
    'target="_blank"', 'hx-boost="false"',
    'name="q" value="ACME"', 'name="estado[]" value="nuevo"', 'name="estado[]" value="interesado"',
    'name="period" data-core-select data-core-select-engine="native"',
    'name="month" value="2026-09"', 'name="year" value="2026" min="2000" max="2100"',
    'data-exp-range', 'name="from"', 'name="to"',
    'value="all"', 'value="month"', 'value="year"', 'value="range"',
    'onchange="this.form.querySelector', 'data-exp-month', 'data-exp-year',
    'name="format" value="csv"', 'name="format" value="xls"', 'name="format" value="pdf"',
    'ui-field-fixture-select-sm', 'ui-field-fixture-text-sm',
    'ui-button-fixture-secondary-sm', 'ui-button-fixture-primary-sm',
] as $contract) {
    $assert(str_contains($html, $contract), 'Falta en el menú de exportación: ' . $contract);
}

$assert(count($GLOBALS['captacionExportFieldCalls']) === 5, 'Los cinco campos visibles pasan por la primitiva UI.');
$assert(count(array_filter($GLOBALS['captacionExportFieldCalls'], static fn(array $call): bool => $call[0] === 'select')) === 1,
    'El periodo usa la variante select.');
$assert(count(array_filter($GLOBALS['captacionExportFieldCalls'], static fn(array $call): bool => $call[0] === 'text')) === 4,
    'Mes, año y fechas usan la variante text.');
$assert(count($GLOBALS['captacionExportButtonCalls']) === 4, 'El trigger y los tres formatos pasan por la primitiva de botón.');
$assert(count(array_filter($GLOBALS['captacionExportButtonCalls'], static fn(array $call): bool => $call[0] === 'primary')) === 1,
    'PDF conserva su jerarquía primaria.');

$manifest = json_decode((string)file_get_contents(__DIR__ . '/../modules/captacion_vehiculos/manifest.json'), true);
$actions = array_column($manifest['actions'] ?? [], null, 'id');
foreach ([
    'captacion_export' => ['capt_panel', 'captacion_export.php', 'capt_panel.ver'],
    'archivo_export' => ['capt_archivo', 'archivo_export.php', 'capt_archivo.ver'],
] as $id => [$view, $file, $permission]) {
    $action = $actions[$id] ?? [];
    $assert(($action['view'] ?? null) === $view, $id . ' conserva su vista del manifest.');
    $assert(($action['file'] ?? null) === $file, $id . ' conserva su action del manifest.');
    $assert(($action['permission'] ?? null) === $permission, $id . ' conserva su permiso del manifest.');
    $assert(($action['methods'] ?? null) === ['POST'], $id . ' conserva POST como único método.');
}

foreach ([
    ['panel.php', 'router.php?view=capt_panel&action=captacion_export'],
    ['archivo.php', 'router.php?view=capt_archivo&action=archivo_export'],
] as [$viewFile, $actionUrl]) {
    $viewSource = (string)file_get_contents(__DIR__ . '/../modules/captacion_vehiculos/views/' . $viewFile);
    $assert(str_contains($viewSource, "cv_export_menu('" . $actionUrl . "'"),
        $viewFile . ' debe seguir usando el menú compartido con su action original.');
}

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "OK: exportación de Captación conserva POST/filtros/periodos/formatos y usa primitivas UI/CoreSelect.\n";
