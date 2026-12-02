<?php

declare(strict_types=1);

$root = __DIR__ . '/../modules/captacion_vehiculos';
$view = (string)file_get_contents($root . '/views/ranking.php');
$action = (string)file_get_contents($root . '/actions/ranking_export.php');
$manifest = json_decode((string)file_get_contents($root . '/manifest.json'), true);
$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) $failures[] = $message;
};

foreach ([
    'action="router.php?view=capt_ranking&action=ranking_export"',
    'method="POST"', 'hx-boost="false"', 'target="_blank"',
    'name="plat"', 'name="tipo"', 'name="desde"', 'name="hasta"',
    'name="period" data-core-select data-core-select-engine="native"',
    'name="month"', 'name="year"', 'min="2000" max="2100"',
    'name="from"', 'name="to"', 'name="cols[]"',
    'name="format" value="csv"', 'name="format" value="xls"', 'name="format" value="pdf"',
    'hx-get="router.php?view=capt_ranking"', 'hx-target="#cv-ranking-region"',
    'hx-swap="outerHTML"', 'hx-trigger="submit, change, input delay:400ms"', 'hx-sync="this:replace"',
    "['desde', 'hasta', 'plat', 'tipo']", "htmx:afterSettle",
] as $contract) {
    $assert(str_contains($view, $contract), 'Falta en ranking.php: ' . $contract);
}

$assert(substr_count($view, "ui_field_classes('select'") === 3,
    'Periodo, plataforma y tipo deben usar la variante select de CoreField.');
$assert(substr_count($view, "ui_field_classes('text'") === 6,
    'Mes, año y las cuatro fechas deben usar la variante text de CoreField.');
$assert(substr_count($view, "ui_field_classes('choice'") === 1,
    'Las casillas cols[] deben usar CoreChoice.');
$assert(substr_count($view, 'ui_button_classes(') === 4,
    'El trigger y los tres formatos deben usar CoreButton.');
$assert(preg_match('/<input type="date" name="desde"[\s\S]{0,140}ui_field_classes\(/', $view) === 1,
    'La fecha Desde del filtro debe recibir piel CoreField, no clases de label.');
$assert(preg_match('/<input type="date" name="hasta"[\s\S]{0,140}ui_field_classes\(/', $view) === 1,
    'La fecha Hasta del filtro debe recibir piel CoreField, no clases de label.');

$rankingExport = array_column($manifest['actions'] ?? [], null, 'id')['ranking_export'] ?? [];
$assert(($rankingExport['view'] ?? null) === 'capt_ranking', 'ranking_export conserva su vista del manifest.');
$assert(($rankingExport['file'] ?? null) === 'ranking_export.php', 'ranking_export conserva su action del manifest.');
$assert(($rankingExport['permission'] ?? null) === 'capt_ranking.ver', 'ranking_export conserva su permiso.');
$assert(($rankingExport['methods'] ?? null) === ['POST'], 'ranking_export conserva POST como único método.');
foreach (['cv_export_period($_POST)', '$_POST[\'desde\']', '$_POST[\'hasta\']', '$_POST[\'plat\']', '$_POST[\'tipo\']', '$_POST[\'cols\']', '$_POST[\'format\']'] as $contract) {
    $assert(str_contains($action, $contract), 'ranking_export debe seguir consumiendo ' . $contract . '.');
}

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "OK: ranking conserva filtros GET/HTMX y exportación POST/columnas/permisos con primitivas UI.\n";
