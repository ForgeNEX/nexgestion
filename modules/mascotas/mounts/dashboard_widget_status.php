<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_dashboard_metrics.php';
$metrics = clientes_peludos_dashboard_metrics($pdo);

$statusChartConfig = [
    'type' => 'donut',
    'height' => 240,
    'series' => $metrics['status_series'] ?? [1],
    'labels' => $metrics['status_labels'] ?? ['Sin datos'],
    'colors' => ['#10B981', '#F59E0B', '#94A3B8'],
    'legend' => ['position' => 'bottom'],
    'dataLabels' => ['enabled' => false],
    'plotOptions' => ['pie' => ['donut' => ['size' => '62%']]],
];
?>
<div data-module-root="clientes_peludos_dashboard_status" class="rounded-md border border-secondary/15 bg-surface px-3 py-3">
    <p class="label-mono text-[10px] text-secondary uppercase mb-2">Estado de expedientes</p>
    <div data-crm-chart="echarts" data-chart-config="<?php echo s((string) json_encode($statusChartConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>" class="w-full"></div>
</div>
