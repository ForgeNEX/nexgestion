<?php

declare(strict_types=1);

require_once __DIR__ . '/../actions/_common.php';

if (!isset($report_catalog) || !($report_catalog instanceof \App\Reports\ReportCatalog)) {
    return;
}

$contractContext = static function (\PDO $pdo, array $filters, string $prefix): array {
    $scope = energia_contract_context_scope($pdo, $filters, 'c', $prefix . '_access');
    $roles = energia_contract_role_filters($pdo, $filters);
    $period = energia_contract_period_filters($filters, 'c');
    $where = array_merge(
        (array) ($scope['where'] ?? []),
        (array) ($roles['where'] ?? []),
        (array) ($period['where'] ?? []),
        [energia_contract_active_where($pdo, 'c')]
    );
    return [
        'where' => $where,
        'params' => array_merge(
            (array) ($scope['params'] ?? []),
            (array) ($roles['params'] ?? []),
            (array) ($period['params'] ?? [])
        ),
        'from' => (string) ($period['desde'] ?? ''),
        'to' => (string) ($period['hasta'] ?? ''),
    ];
};

$contractColumns = [
    ['key' => 'label', 'label' => 'Categoría', 'type' => 'text'],
    ['key' => 'total', 'label' => 'Contratos', 'type' => 'integer'],
    ['key' => 'percentage', 'label' => '%', 'type' => 'percent'],
];

$registerContractBreakdown = static function (string $id, string $group, string $groupLabel, string $title, string $summary, string $icon, string $dimension, array $labels) use ($report_catalog, $contractContext, $contractColumns): void {
    $report_catalog->register([
        'id' => $id,
        'module' => 'energia',
        'section' => 'modulos',
        'section_label' => 'Módulos',
        'group' => $group,
        'group_label' => $groupLabel,
        'title' => $title,
        'summary' => $summary,
        'icon' => $icon,
        'order' => $dimension === 'estado' ? 10 : 20,
        'group_order' => $group === 'contratos' ? 10 : 30,
        'permission' => 'energia_informes.ver',
        'export_permission' => 'energia_informes.exportar',
        'formats' => ['csv', 'xlsx', 'pdf'],
        'filters' => [
            ['id' => 'from', 'type' => 'date', 'label' => 'Desde'],
            ['id' => 'to', 'type' => 'date', 'label' => 'Hasta'],
        ],
        'columns' => $contractColumns,
        'provider' => static function (\PDO $pdo, array $filters) use ($contractContext, $contractColumns, $dimension, $labels, $title): \App\Reports\ReportResult {
            $context = $contractContext($pdo, $filters, 'energia_reports_' . $dimension);
            $where = $context['where'];
            $params = $context['params'];
            $expression = $dimension === 'servicio'
                ? "COALESCE(NULLIF(TRIM(c.servicio), ''), 'sin_servicio')"
                : "COALESCE(NULLIF(TRIM(c.estado), ''), 'sin_estado')";
            $sql = 'SELECT ' . $expression . ' AS report_key, COUNT(*) AS total FROM mod_energia_contratos c LEFT JOIN mod_energia_gerencias g ON g.id = c.gerencia_id'
                . ($where !== [] ? ' WHERE ' . implode(' AND ', $where) : '')
                . ' GROUP BY ' . $expression . ' ORDER BY total DESC, report_key ASC';
            $statement = $pdo->prepare($sql);
            $statement->execute($params);
            $rawRows = $statement->fetchAll(\PDO::FETCH_ASSOC) ?: [];
            $total = array_sum(array_map(static fn (array $row): int => (int) ($row['total'] ?? 0), $rawRows));
            $rows = [];
            $chartLabels = [];
            $chartValues = [];
            foreach ($rawRows as $rawRow) {
                $key = (string) ($rawRow['report_key'] ?? 'sin_categoria');
                $count = (int) ($rawRow['total'] ?? 0);
                $label = $labels[$key] ?? ucfirst(str_replace('_', ' ', $key));
                $rows[] = [
                    'label' => $label,
                    'total' => $count,
                    'percentage' => $total > 0 ? round(($count / $total) * 100, 1) : 0.0,
                    'detail_url' => 'router.php?view=energia_contratos&modo=lista&'
                        . ($dimension === 'servicio' ? 'energia-servicio=' : 'energia-estado=') . urlencode($key),
                ];
                $chartLabels[] = $label;
                $chartValues[] = $count;
            }
            return new \App\Reports\ReportResult(
                $contractColumns,
                $rows,
                ['title' => $title, 'from' => $context['from'], 'to' => $context['to'], 'generated_at' => date('c')],
                ['total' => $total],
                [['id' => 'energia_' . $dimension, 'type' => 'donut', 'height' => 320, 'labels' => $chartLabels, 'values' => $chartValues]]
            );
        },
    ]);
};

$registerContractBreakdown(
    'energia.contratos_estado',
    'contratos',
    'Contratos',
    'Contratos por estado',
    'Distribución de contratos activos por etapa operativa, respetando el alcance comercial del usuario.',
    'kanban-square',
    'estado',
    [
        'borrador' => 'Borrador',
        'pendiente_comprobacion' => 'Pendiente de comprobación',
        'activo' => 'Activo',
        'cancelado' => 'Cancelado',
        'baja' => 'Baja',
        'sin_estado' => 'Sin estado',
    ]
);

$registerContractBreakdown(
    'energia.contratos_servicio',
    'contratos',
    'Contratos',
    'Contratos por servicio',
    'Lectura de la cartera por tipo de suministro: energía, telecomunicaciones y servicios asociados.',
    'layers-3',
    'servicio',
    energia_service_labels()
);

$report_catalog->register([
    'id' => 'energia.incidencias_prioridad',
    'module' => 'energia',
    'section' => 'modulos',
    'section_label' => 'Módulos',
    'group' => 'operaciones',
    'group_label' => 'Operaciones',
    'title' => 'Incidencias abiertas por prioridad',
    'summary' => 'Cola de incidencias contractuales abiertas, separada por prioridad y limitada a la cartera visible.',
    'icon' => 'siren',
    'order' => 10,
    'group_order' => 20,
    'permission' => 'energia_informes.ver',
    'export_permission' => 'energia_informes.exportar',
    'formats' => ['csv', 'xlsx', 'pdf'],
    'filters' => [
        ['id' => 'from', 'type' => 'date', 'label' => 'Desde'],
        ['id' => 'to', 'type' => 'date', 'label' => 'Hasta'],
    ],
    'columns' => [
        ['key' => 'label', 'label' => 'Prioridad', 'type' => 'text'],
        ['key' => 'total', 'label' => 'Incidencias', 'type' => 'integer'],
        ['key' => 'percentage', 'label' => '%', 'type' => 'percent'],
    ],
    'provider' => static function (\PDO $pdo, array $filters): \App\Reports\ReportResult {
        $columns = [
            ['key' => 'label', 'label' => 'Prioridad', 'type' => 'text'],
            ['key' => 'total', 'label' => 'Incidencias', 'type' => 'integer'],
            ['key' => 'percentage', 'label' => '%', 'type' => 'percent'],
        ];
        if (!energia_table_exists($pdo, 'mod_energia_incidencias')) {
            return new \App\Reports\ReportResult($columns, [], ['title' => 'Incidencias abiertas', 'generated_at' => date('c')], ['total' => 0]);
        }
        $scope = energia_contract_context_scope($pdo, $filters, 'c', 'energia_reports_incidents');
        $roles = energia_contract_role_filters($pdo, $filters);
        $where = array_merge(
            ['i.estado = :incident_status', 'i.opened_at >= :incident_from', 'i.opened_at < :incident_to', energia_contract_active_where($pdo, 'c')],
            (array) ($scope['where'] ?? []),
            (array) ($roles['where'] ?? [])
        );
        $from = trim((string) ($filters['from'] ?? date('Y-m-01')));
        $to = trim((string) ($filters['to'] ?? date('Y-m-d')));
        $toExclusive = (new \DateTimeImmutable($to . ' 00:00:00'))->modify('+1 day')->format('Y-m-d H:i:s');
        $params = array_merge(
            [':incident_status' => 'abierta', ':incident_from' => $from . ' 00:00:00', ':incident_to' => $toExclusive],
            (array) ($scope['params'] ?? []),
            (array) ($roles['params'] ?? [])
        );
        $statement = $pdo->prepare('SELECT COALESCE(NULLIF(TRIM(i.prioridad), \'\'), \'media\') AS report_key, COUNT(*) AS total FROM mod_energia_incidencias i INNER JOIN mod_energia_contratos c ON c.id = i.contrato_id LEFT JOIN mod_energia_gerencias g ON g.id = c.gerencia_id WHERE ' . implode(' AND ', $where) . ' GROUP BY COALESCE(NULLIF(TRIM(i.prioridad), \'\'), \'media\') ORDER BY total DESC, report_key ASC');
        $statement->execute($params);
        $labels = ['critica' => 'Crítica', 'alta' => 'Alta', 'media' => 'Media', 'baja' => 'Baja'];
        $rawRows = $statement->fetchAll(\PDO::FETCH_ASSOC) ?: [];
        $total = array_sum(array_map(static fn (array $row): int => (int) ($row['total'] ?? 0), $rawRows));
        $rows = [];
        $chartLabels = [];
        $chartValues = [];
        foreach ($rawRows as $rawRow) {
            $key = (string) ($rawRow['report_key'] ?? 'media');
            $count = (int) ($rawRow['total'] ?? 0);
            $label = $labels[$key] ?? ucfirst($key);
            $rows[] = ['label' => $label, 'total' => $count, 'percentage' => $total > 0 ? round(($count / $total) * 100, 1) : 0.0, 'detail_url' => 'router.php?view=energia_operaciones'];
            $chartLabels[] = $label;
            $chartValues[] = $count;
        }
        return new \App\Reports\ReportResult($columns, $rows, ['title' => 'Incidencias abiertas por prioridad', 'from' => $from, 'to' => $to, 'generated_at' => date('c')], ['total' => $total], [['id' => 'energia_incidents', 'type' => 'donut', 'height' => 320, 'labels' => $chartLabels, 'values' => $chartValues]]);
    },
]);

$report_catalog->register([
    'id' => 'energia.liquidaciones_estado',
    'module' => 'energia',
    'section' => 'modulos',
    'section_label' => 'Módulos',
    'group' => 'liquidaciones',
    'group_label' => 'Liquidaciones',
    'title' => 'Liquidaciones por estado',
    'summary' => 'Seguimiento del ciclo de cierre de liquidaciones, sin mezclarlo con los informes comerciales de contratos.',
    'icon' => 'wallet-cards',
    'order' => 10,
    'group_order' => 10,
    'permission' => 'energia_liquidaciones.ver',
    'export_permission' => 'energia_liquidaciones.exportar',
    'formats' => ['csv', 'xlsx', 'pdf'],
    'filters' => [
        ['id' => 'from', 'type' => 'date', 'label' => 'Desde'],
        ['id' => 'to', 'type' => 'date', 'label' => 'Hasta'],
    ],
    'columns' => [
        ['key' => 'label', 'label' => 'Estado', 'type' => 'text'],
        ['key' => 'total', 'label' => 'Periodos', 'type' => 'integer'],
        ['key' => 'percentage', 'label' => '%', 'type' => 'percent'],
    ],
    'provider' => static function (\PDO $pdo, array $filters): \App\Reports\ReportResult {
        $columns = [
            ['key' => 'label', 'label' => 'Estado', 'type' => 'text'],
            ['key' => 'total', 'label' => 'Periodos', 'type' => 'integer'],
            ['key' => 'percentage', 'label' => '%', 'type' => 'percent'],
        ];
        if (!energia_table_exists($pdo, 'mod_energia_liquidaciones')) {
            return new \App\Reports\ReportResult($columns, [], ['title' => 'Liquidaciones por estado', 'generated_at' => date('c')], ['total' => 0]);
        }
        $from = trim((string) ($filters['from'] ?? date('Y-m-01')));
        $to = trim((string) ($filters['to'] ?? date('Y-m-d')));
        $toExclusive = (new \DateTimeImmutable($to . ' 00:00:00'))->modify('+1 day')->format('Y-m-d H:i:s');
        $statement = $pdo->prepare("SELECT COALESCE(NULLIF(TRIM(estado), ''), 'borrador') AS report_key, COUNT(*) AS total FROM mod_energia_liquidaciones WHERE created_at >= :from_date AND created_at < :to_exclusive GROUP BY COALESCE(NULLIF(TRIM(estado), ''), 'borrador') ORDER BY total DESC, report_key ASC");
        $statement->execute([':from_date' => $from . ' 00:00:00', ':to_exclusive' => $toExclusive]);
        $labels = ['borrador' => 'Borrador', 'cerrada' => 'Cerrada', 'aprobada' => 'Aprobada', 'pagada' => 'Pagada'];
        $rawRows = $statement->fetchAll(\PDO::FETCH_ASSOC) ?: [];
        $total = array_sum(array_map(static fn (array $row): int => (int) ($row['total'] ?? 0), $rawRows));
        $rows = [];
        $chartLabels = [];
        $chartValues = [];
        foreach ($rawRows as $rawRow) {
            $key = (string) ($rawRow['report_key'] ?? 'borrador');
            $count = (int) ($rawRow['total'] ?? 0);
            $label = $labels[$key] ?? ucfirst($key);
            $rows[] = ['label' => $label, 'total' => $count, 'percentage' => $total > 0 ? round(($count / $total) * 100, 1) : 0.0, 'detail_url' => 'router.php?view=energia_liquidaciones&liq_estado=' . urlencode($key)];
            $chartLabels[] = $label;
            $chartValues[] = $count;
        }
        return new \App\Reports\ReportResult($columns, $rows, ['title' => 'Liquidaciones por estado', 'from' => $from, 'to' => $to, 'generated_at' => date('c')], ['total' => $total], [['id' => 'energia_liquidations', 'type' => 'donut', 'height' => 320, 'labels' => $chartLabels, 'values' => $chartValues]]);
    },
]);
