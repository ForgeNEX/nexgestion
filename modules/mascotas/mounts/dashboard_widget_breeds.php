<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_dashboard_metrics.php';
$metrics = clientes_peludos_dashboard_metrics($pdo);

$breedChartConfig = [
    'type' => 'bar',
    'height' => 240,
    'series' => [
        ['name' => 'Mascotas', 'data' => $metrics['breed_series'] ?? [0]],
    ],
    'categories' => $metrics['breed_labels'] ?? ['Sin raza'],
    'plotOptions' => [
        'bar' => [
            'horizontal' => true,
            'borderRadius' => 4,
            'barHeight' => '58%',
        ],
    ],
    'dataLabels' => ['enabled' => true],
    'colors' => ['#6366F1'],
];
?>
<div data-module-root="clientes_peludos_dashboard_breeds" class="rounded-md border border-secondary/15 bg-surface px-3 py-3">
    <p class="label-mono text-[10px] text-secondary uppercase mb-2">Distribución por raza</p>
    <div data-crm-chart="echarts" data-chart-config="<?php echo s((string) json_encode($breedChartConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>" class="w-full"></div>
</div>
