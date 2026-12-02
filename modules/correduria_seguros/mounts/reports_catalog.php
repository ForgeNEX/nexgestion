<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/mod_informes.php';

if (!isset($report_catalog) || !($report_catalog instanceof \App\Reports\ReportCatalog)) {
    return;
}

$legacyToCoreResult = static function (array $legacy, array $columns, string $title, array $filters): \App\Reports\ReportResult {
    $rows = [];
    foreach ((array) ($legacy['rows'] ?? []) as $legacyRow) {
        $values = array_values((array) $legacyRow);
        $row = [];
        foreach ($columns as $index => $column) {
            $row[(string) ($column['key'] ?? ('column_' . $index))] = $values[$index] ?? '';
        }
        $rows[] = $row;
    }

    $charts = [];
    $legacyChart = (array) (($legacy['charts'] ?? [])[0] ?? []);
    $config = (array) ($legacyChart['config'] ?? []);
    $chartConfig = (array) ($config['chart'] ?? []);
    $chartType = strtolower(trim((string) ($chartConfig['type'] ?? $legacyChart['type'] ?? '')));
    $chartType = $chartType === 'area' ? 'line' : ($chartType === 'donut' ? 'donut' : $chartType);
    $labels = array_values((array) ($config['labels'] ?? ($config['xaxis']['categories'] ?? [])));
    $series = array_values((array) ($config['series'] ?? []));
    $values = [];
    if ($series !== [] && !is_array($series[0] ?? null)) {
        $values = $series;
    } elseif (is_array($series[0] ?? null)) {
        $values = array_values((array) ($series[0]['data'] ?? []));
    }
    if ($labels === [] && $rows !== []) {
        $firstKey = (string) ($columns[0]['key'] ?? '');
        $labels = array_map(static fn (array $row): string => (string) ($row[$firstKey] ?? ''), $rows);
    }
    if ($chartType !== '' && $values !== []) {
        $charts[] = [
            'id' => 'correduria_' . md5($title),
            'type' => $chartType,
            'height' => (int) ($chartConfig['height'] ?? 280),
            'labels' => $labels,
            'values' => $values,
        ];
    }

    return new \App\Reports\ReportResult(
        $columns,
        $rows,
        [
            'title' => $title,
            'from' => (string) ($filters['from'] ?? ''),
            'to' => (string) ($filters['to'] ?? ''),
            'generated_at' => date('c'),
        ],
        ['total' => count($rows)],
        $charts
    );
};

$register = static function (array $definition) use ($report_catalog, $legacyToCoreResult): void {
    $reportKey = (string) $definition['legacy_key'];
    $title = (string) $definition['title'];
    $columns = (array) $definition['columns'];
    unset($definition['legacy_key']);
    $definition['provider'] = static function (\PDO $pdo, array $filters) use ($reportKey, $title, $columns, $legacyToCoreResult): \App\Reports\ReportResult {
        $from = trim((string) ($filters['from'] ?? date('Y-m-01')));
        $to = trim((string) ($filters['to'] ?? date('Y-m-d')));
        $legacy = cs_report_build($pdo, $reportKey, $from, $to, $filters);
        return $legacyToCoreResult($legacy, $columns, $title, ['from' => $from, 'to' => $to]);
    };
    $report_catalog->register($definition);
};

$common = [
    'module' => 'correduria_seguros',
    'section' => 'modulos',
    'section_label' => 'Módulos',
    'permission' => 'correduria_informes.ver',
    'export_permission' => 'correduria_informes.exportar',
    'formats' => ['csv', 'xlsx', 'pdf'],
    'filters' => [
        ['id' => 'from', 'type' => 'date', 'label' => 'Desde'],
        ['id' => 'to', 'type' => 'date', 'label' => 'Hasta'],
    ],
];

$reports = [
    [
        'id' => 'correduria.produccion_agente', 'legacy_key' => 'produccion_agente', 'group' => 'cartera', 'group_label' => 'Cartera', 'group_order' => 10, 'order' => 10,
        'title' => 'Producción por agente', 'summary' => 'Pólizas nuevas, prima, renovaciones y comisión generada por agente.', 'icon' => 'user-check',
        'columns' => [
            ['key' => 'agent_name', 'label' => 'Agente', 'type' => 'text'], ['key' => 'policies_new', 'label' => 'Pólizas nuevas', 'type' => 'text'], ['key' => 'premium', 'label' => 'Prima generada', 'type' => 'text'], ['key' => 'renewals', 'label' => 'Renovaciones', 'type' => 'text'], ['key' => 'commission', 'label' => 'Comisión', 'type' => 'text'],
        ],
    ],
    [
        'id' => 'correduria.produccion_ramo', 'legacy_key' => 'produccion_ramo', 'group' => 'cartera', 'group_label' => 'Cartera', 'group_order' => 10, 'order' => 20,
        'title' => 'Producción por ramo', 'summary' => 'Cartera activa y nueva producción distribuida por tipo de seguro.', 'icon' => 'shapes',
        'columns' => [
            ['key' => 'insurance_type', 'label' => 'Ramo', 'type' => 'text'], ['key' => 'active_policies', 'label' => 'Pólizas activas', 'type' => 'text'], ['key' => 'portfolio_premium', 'label' => 'Prima cartera', 'type' => 'text'], ['key' => 'portfolio_pct', 'label' => '% cartera', 'type' => 'text'], ['key' => 'new_business', 'label' => 'Nueva producción', 'type' => 'text'],
        ],
    ],
    [
        'id' => 'correduria.produccion_compania', 'legacy_key' => 'produccion_compania', 'group' => 'cartera', 'group_label' => 'Cartera', 'group_order' => 10, 'order' => 30,
        'title' => 'Producción por compañía', 'summary' => 'Volumen, prima, comisiones y ratio de siniestralidad por aseguradora.', 'icon' => 'building-2',
        'columns' => [
            ['key' => 'company_name', 'label' => 'Compañía', 'type' => 'text'], ['key' => 'active_policies', 'label' => 'Pólizas activas', 'type' => 'text'], ['key' => 'premium', 'label' => 'Prima', 'type' => 'text'], ['key' => 'commission', 'label' => 'Comisión acumulada', 'type' => 'text'], ['key' => 'loss_ratio', 'label' => 'Ratio siniestralidad', 'type' => 'text'],
        ],
    ],
    [
        'id' => 'correduria.evolucion_cartera', 'legacy_key' => 'evolucion_cartera', 'group' => 'cartera', 'group_label' => 'Cartera', 'group_order' => 10, 'order' => 40,
        'title' => 'Evolución de cartera', 'summary' => 'Seguimiento mensual de pólizas vigentes y prima en cartera durante 24 meses.', 'icon' => 'line-chart',
        'columns' => [
            ['key' => 'month', 'label' => 'Mes', 'type' => 'text'], ['key' => 'active_policies', 'label' => 'Pólizas vigentes', 'type' => 'text'], ['key' => 'portfolio_premium', 'label' => 'Prima en cartera', 'type' => 'text'],
        ],
    ],
    [
        'id' => 'correduria.tasa_renovacion', 'legacy_key' => 'tasa_renovacion', 'group' => 'renovaciones', 'group_label' => 'Renovaciones', 'group_order' => 20, 'order' => 10,
        'title' => 'Tasa de renovación', 'summary' => 'Renovaciones ganadas y perdidas con tasa por agente o ramo.', 'icon' => 'refresh-ccw',
        'columns' => [
            ['key' => 'scope_name', 'label' => 'Agente / ramo', 'type' => 'text'], ['key' => 'renewed', 'label' => 'Renovadas', 'type' => 'text'], ['key' => 'lost', 'label' => 'Perdidas', 'type' => 'text'], ['key' => 'renewal_rate', 'label' => 'Tasa', 'type' => 'text'],
        ],
    ],
    [
        'id' => 'correduria.tasa_cancelacion', 'legacy_key' => 'tasa_cancelacion', 'group' => 'renovaciones', 'group_label' => 'Renovaciones', 'group_order' => 20, 'order' => 20,
        'title' => 'Tasa de cancelación', 'summary' => 'Pólizas canceladas y prima perdida por ramo en el periodo.', 'icon' => 'shield-off',
        'columns' => [
            ['key' => 'insurance_type', 'label' => 'Ramo', 'type' => 'text'], ['key' => 'cancelled_policies', 'label' => 'Pólizas canceladas', 'type' => 'text'], ['key' => 'lost_premium', 'label' => 'Prima perdida', 'type' => 'text'],
        ],
    ],
    [
        'id' => 'correduria.siniestralidad', 'legacy_key' => 'siniestralidad', 'group' => 'siniestros', 'group_label' => 'Siniestros', 'group_order' => 30, 'order' => 10,
        'title' => 'Siniestralidad', 'summary' => 'Siniestros, coste medio, tiempos de resolución e importes por tipo.', 'icon' => 'triangle-alert',
        'columns' => [
            ['key' => 'insurance_type', 'label' => 'Tipo', 'type' => 'text'], ['key' => 'claims', 'label' => 'Siniestros', 'type' => 'text'], ['key' => 'average_cost', 'label' => 'Coste medio', 'type' => 'text'], ['key' => 'average_resolution', 'label' => 'T. medio resolución', 'type' => 'text'], ['key' => 'estimated', 'label' => 'Estimado', 'type' => 'text'], ['key' => 'settled', 'label' => 'Liquidado', 'type' => 'text'],
        ],
    ],
    [
        'id' => 'correduria.comisiones', 'legacy_key' => 'comisiones', 'group' => 'finanzas', 'group_label' => 'Finanzas', 'group_order' => 40, 'order' => 10,
        'title' => 'Análisis de comisiones', 'summary' => 'Comisión pendiente, pagada y total acumulado por agente.', 'icon' => 'euro',
        'columns' => [
            ['key' => 'agent_name', 'label' => 'Agente', 'type' => 'text'], ['key' => 'pending', 'label' => 'Pendiente', 'type' => 'text'], ['key' => 'paid', 'label' => 'Pagada', 'type' => 'text'], ['key' => 'total', 'label' => 'Total', 'type' => 'text'],
        ],
    ],
    [
        'id' => 'correduria.pipeline', 'legacy_key' => 'pipeline', 'group' => 'comercial', 'group_label' => 'Comercial', 'group_order' => 50, 'order' => 10,
        'title' => 'Pipeline y forecast', 'summary' => 'Prospectos por etapa, valor estimado y previsión ponderada de cierre.', 'icon' => 'trending-up',
        'columns' => [
            ['key' => 'stage_name', 'label' => 'Etapa', 'type' => 'text'], ['key' => 'leads', 'label' => 'Leads', 'type' => 'text'], ['key' => 'estimated_value', 'label' => 'Valor estimado', 'type' => 'text'], ['key' => 'probability', 'label' => 'Probabilidad', 'type' => 'text'], ['key' => 'weighted_forecast', 'label' => 'Forecast ponderado', 'type' => 'text'],
        ],
    ],
    [
        'id' => 'correduria.cumplimiento', 'legacy_key' => 'cumplimiento', 'group' => 'cumplimiento', 'group_label' => 'Cumplimiento', 'group_order' => 60, 'order' => 10,
        'title' => 'Cumplimiento DGSFP', 'summary' => 'Documentación pendiente o caducada y situación de consentimiento RGPD.', 'icon' => 'scale',
        'columns' => [
            ['key' => 'client_name', 'label' => 'Cliente', 'type' => 'text'], ['key' => 'document', 'label' => 'Documento', 'type' => 'text'], ['key' => 'status', 'label' => 'Estado', 'type' => 'text'], ['key' => 'expiry', 'label' => 'Caducidad', 'type' => 'text'],
        ],
    ],
];

foreach ($reports as $report) {
    $register(array_merge($common, $report));
}
