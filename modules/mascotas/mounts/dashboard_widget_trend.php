<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_dashboard_metrics.php';
$metrics = clientes_peludos_dashboard_metrics($pdo);

$trendChartConfig = [
    'type' => 'line',
    'height' => 240,
    'series' => [
        ['name' => 'Altas', 'data' => $metrics['trend_series'] ?? [0]],
    ],
    'categories' => $metrics['trend_labels'] ?? ['-'],
    'stroke' => ['width' => 3, 'curve' => 'smooth'],
    'dataLabels' => ['enabled' => false],
    'colors' => ['#06B6D4'],
];
?>
<div data-module-root="clientes_peludos_dashboard_trend" class="rounded-md border border-secondary/15 bg-surface px-3 py-3">
    <p class="label-mono text-[10px] text-secondary uppercase mb-2">Evolución de altas (15 días)</p>
    <div data-crm-chart="echarts" data-chart-config="<?php echo s((string) json_encode($trendChartConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>" class="w-full"></div>
</div>
