<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$panel = (string) file_get_contents($root . '/modules/gastos/views/panel.php');
$partial = (string) file_get_contents($root . '/views/partials/core_kpi_card.php');

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$kpiGridStart = strpos($panel, '<div class="grid min-w-0 grid-cols-1 gap-4 md:grid-cols-3">');
$nextSectionStart = $kpiGridStart === false
    ? false
    : strpos($panel, '<section class="bg-surface rounded-lg', $kpiGridStart);
$kpiGrid = ($kpiGridStart !== false && $nextSectionStart !== false)
    ? substr($panel, $kpiGridStart, $nextSectionStart - $kpiGridStart)
    : '';
$assert(
    $kpiGrid !== ''
        && str_contains($kpiGrid, "'id' => 'gastos_ingresos'")
        && str_contains($kpiGrid, "'id' => 'gastos_gastos'")
        && str_contains($kpiGrid, "'id' => 'gastos_balance'")
        && str_contains($kpiGrid, "'value' => number_format(\$kpiBalance, 2)")
        && str_contains($kpiGrid, "'tone' => \$kpiBalance >= 0 ? 'success' : 'danger'")
        && str_contains($kpiGrid, "\$coreKpiCard['surface'] = true")
        && str_contains($kpiGrid, "include __DIR__ . '/../../../views/partials/core_kpi_card.php';")
        && !str_contains($kpiGrid, 'text-emerald-700')
        && !str_contains($kpiGrid, 'text-red-700')
        && !str_contains($kpiGrid, "'description'")
        && !str_contains($kpiGrid, "'meta'"),
    'Los tres KPI de Gastos adoptan CoreKpiCard sin colores físicos, tooltip ni badge local.'
);
$assert(
    str_contains($panel, "'q' => trim((string) (\$_GET['q'] ?? ''))")
        && str_contains($panel, "'account_id' => (int) (\$_GET['account_id'] ?? 0)")
        && str_contains($panel, "'category_id' => (int) (\$_GET['category_id'] ?? 0)")
        && str_contains($panel, "'client_id' => (int) (\$_GET['client_id'] ?? 0)")
        && str_contains($panel, "'date_from' => trim((string) (\$_GET['date_from'] ?? ''))")
        && str_contains($panel, "'date_to' => trim((string) (\$_GET['date_to'] ?? ''))")
        && str_contains($panel, '$kpiBalance = $kpiIncome - $kpiExpense'),
    'Gastos conserva filtros y cálculo de dominio del Balance.'
);
$assert(
    str_contains($panel, 'hx-get="router.php?view=gastos_panel"')
        && str_contains($panel, 'hx-target="#main-content"')
        && str_contains($panel, 'hx-swap="innerHTML"')
        && str_contains($partial, "'data-ds-component' => 'kpi-card'"),
    'Gastos mantiene el contrato HTMX del panel y consume la primitive compartida.'
);

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
