<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$partial = (string) file_get_contents($root . '/views/partials/core_kpi_card.php');
$dashboard = (string) file_get_contents($root . '/views/dashboard.php');
$theme = (string) file_get_contents($root . '/assets/css/theme-runtime-v2.css');

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$assert(
    str_contains($partial, "'data-core-kpi-card' => '1'")
        && str_contains($partial, "CONTRATO_CORE_KPI_CARD.md")
        && str_contains($partial, 'data-ds-accent-role="label"')
        && str_contains($partial, 'data-ds-accent-role="value"')
        && str_contains($partial, 'data-core-kpi-card-region="trend"')
        && str_contains($partial, 'core-kpi-card__sparkline')
        && str_contains($partial, "'type' => 'sparkline'")
        && str_contains($partial, 'data-crm-chart-variant="sparkline"')
        && !str_contains($partial, 'data-core-pines-tooltip')
        && !str_contains($partial, 'data-ds-component="badge"'),
    'CoreKpiCard fija una composición simple con visual compacta, sin tooltip ni badge.'
);
$assert(
    str_contains($dashboard, '$dashboardKpiCards = [')
        && str_contains($dashboard, "'kpi_users' => ['label' => 'Usuarios'")
        && str_contains($dashboard, "'kpi_clients' => [")
        && str_contains($dashboard, "'href' => 'admin.php?view=clientes&modo=lista'")
        && str_contains($dashboard, "'kpi_conversion_rate_30d' => [")
        && str_contains($dashboard, '$coreKpiCard = $dashboardKpiCards[$widgetId] ?? [];')
        && str_contains($dashboard, "include __DIR__ . '/partials/core_kpi_card.php';")
        && str_contains($dashboard, "'series' => \$values")
        && !str_contains($dashboard, "dashboardTooltipMap['kpi_")
        && !str_contains($dashboard, "<?php elseif (\$widgetId === 'kpi_"),
    'Los once KPI del Dashboard CRM consumen una única composición y conservan sus datos y navegación.'
);
$assert(
    str_contains($theme, '--core-kpi-sparkline-width')
        && str_contains($theme, 'pointer-events: none;')
        && str_contains((string) file_get_contents($root . '/assets/js/core-echarts.js'), "type === 'sparkline'")
        && str_contains((string) file_get_contents($root . '/assets/js/core-echarts.js'), 'legend: { show: false }')
        && str_contains((string) file_get_contents($root . '/assets/js/core-echarts.js'), 'compact: true'),
    'CoreECharts publica un sparkline compacto, sin ejes, leyenda ni interacción dentro de CoreKpiCard.'
);
$assert(
    str_contains($dashboard, 'data-layout-item="<?php echo s($widgetId); ?>"')
        && str_contains($dashboard, 'data-ds-widget-kind="<?php echo s($kind !== \'\' ? $kind : \'module\'); ?>"')
        // Piloto "color donde importa mirar": el tono de un KPI ya no es una
        // paleta decorativa fija por id (antes: 'kpi_clients' => 'success' sin
        // relación con ningún dato). Ahora sólo se colorea un KPI con una
        // dirección real (trend.tone reutilizado) o un estado de alarma por
        // umbral; el resto cae a 'neutral' explícito.
        && str_contains($dashboard, "'kpi_overdue_tasks' => \$dashboardTasksOverdue > 0 ? 'danger' : 'neutral'")
        && str_contains($dashboard, "'kpi_users' => 'neutral'")
        && str_contains($dashboard, "? 'kpi'")
        && str_contains($dashboard, 'data-dashboard-layout-mode="selection"')
        && str_contains($theme, ':is(#dashboard-layout, #client-profile-layout, #prospect-profile-layout) [data-dashboard-layout-group="kpi"] {')
        && !str_contains($dashboard, 'resizeHandles'),
    'El grid estándar conserva identidad y tono (dirección/estado real, no categoría fija), y los KPI fluyen sin geometría editable.'
);
$assert(
    str_contains($theme, '[data-ds-component="kpi-card"][data-ds-surface="card"]')
        && str_contains($theme, '[data-core-kpi-card="1"] .core-kpi-card__metric-row')
        && str_contains($theme, '[data-core-kpi-card="1"] .core-kpi-card__sparkline')
        && str_contains($theme, 'overflow: clip;')
        && str_contains($theme, 'overflow-wrap: anywhere;')
        && !str_contains($theme, '[data-core-kpi-card="1"] > :is(a, button) > [data-ds-accent-role="value"]'),
    'Theme V2 contiene el valor, la comparativa y el texto sin scroll interior ni desbordamiento.'
);

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
