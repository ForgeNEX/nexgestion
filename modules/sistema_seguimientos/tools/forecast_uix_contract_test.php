<?php

declare(strict_types=1);

$root = dirname(__DIR__, 3);
$moduleRoot = dirname(__DIR__);
$viewPath = $moduleRoot . '/views/forecast.php';
$source = (string) file_get_contents($viewPath);
$manifest = json_decode((string) file_get_contents($moduleRoot . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) $failures[] = $message;
};

$assert(substr_count($source, "include __DIR__ . '/../../../views/partials/core_kpi_card.php';") === 4, 'Las cuatro métricas usan CoreKpiCard.');
$assert(str_contains($source, "ui_button_classes('primary', 'sm')"), 'Capturar snapshot usa CoreButton.');
$assert(!preg_match('/\b(?:bg|text|border)-(?:red|amber|rose|emerald|blue|slate)-\d/', $source), 'La vista no impone una paleta física a sus métricas o controles.');

$forecastView = null;
foreach (($manifest['views'] ?? []) as $view) {
    if (($view['id'] ?? '') === 'gpc_forecast') $forecastView = $view;
}
$assert(($forecastView['file'] ?? '') === 'forecast.php' && ($forecastView['permissions'] ?? []) === ['ver'], 'El manifiesto conserva forecast como vista de sólo lectura.');
$snapshotAction = null;
foreach (($manifest['actions'] ?? []) as $action) {
    if (($action['id'] ?? '') === 'pipeline_snapshot') $snapshotAction = $action;
}
$assert(($snapshotAction['view'] ?? '') === 'gpc_forecast' && ($snapshotAction['permission'] ?? '') === 'gpc_forecast.ver' && ($snapshotAction['methods'] ?? []) === ['GET', 'POST'], 'Snapshot conserva vista, permiso y métodos declarados.');
$assert(is_file($moduleRoot . '/actions/pipeline_snapshot.php'), 'Existe el handler declarado para el snapshot.');

require_once $root . '/helpers.php';
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$GLOBALS['pdo'] = $pdo;
require_once $moduleRoot . '/views/_helpers.php';
$pdo->exec("INSERT INTO mod_gpc_prospects (id, type, name, section, probability_pct, estimated_amount, next_action_date, created_at)
    VALUES (41, 'PERSON', 'Prospecto forecast', 'PROSPECTS', 50, 1200, '2026-10-01', '2026-09-01')");

$_SESSION = ['user_id' => 5];
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET = ['view' => 'gpc_forecast'];
$_POST = [];
$module_action_result = null;
$warnings = [];
set_error_handler(static function (int $severity, string $message) use (&$warnings): bool {
    if ($severity === E_DEPRECATED || $severity === E_USER_DEPRECATED) return true;
    $warnings[] = $message;
    return true;
});
ob_start();
include $viewPath;
$html = (string) ob_get_clean();
restore_error_handler();

$assert($warnings === [], 'La vista renderiza en SQLite :memory: sin warnings: ' . implode(' | ', $warnings));
$assert(substr_count($html, 'data-ds-component="kpi-card"') === 4, 'El render produce las cuatro tarjetas CoreKpiCard.');
$assert(str_contains($html, 'Pipeline total') && preg_match('/1[.,]200 €/', $html) === 1, 'Pipeline conserva etiqueta e importe formateado.');
$assert(str_contains($html, 'Weighted forecast') && str_contains($html, '600 €'), 'Forecast ponderado conserva cálculo e importe.');
$assert(str_contains($html, 'Conversión esperada') && str_contains($html, '50%'), 'Conversión conserva el porcentaje calculado.');
$assert(str_contains($html, 'Ticket medio') && preg_match('/1[.,]200 €/', $html) === 1, 'Ticket medio conserva el cálculo por oportunidad.');
$assert(str_contains($html, 'hx-target="#main-content"') && str_contains($html, 'hx-swap="innerHTML"'), 'La captura mantiene el target/swap HTMX.');
$assert(str_contains($html, 'pipeline_snapshot') && str_contains($html, 'ui-btn'), 'El formulario conserva su acción y usa la primitiva CoreButton.');

if ($failures !== []) {
    fwrite(STDERR, implode("\n", array_map(static fn (string $failure): string => '[FAIL] ' . $failure, $failures)) . "\n");
    exit(1);
}

fwrite(STDOUT, "sistema_seguimientos_forecast_uix_contract_test: OK (SQLite :memory:)\n");
