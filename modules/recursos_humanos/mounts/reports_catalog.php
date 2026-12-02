<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/helpers.php';

if (!isset($report_catalog) || !($report_catalog instanceof \App\Reports\ReportCatalog)) {
    return;
}

$common = [
    'module' => 'recursos_humanos',
    'section' => 'modulos',
    'section_label' => 'Módulos',
    'formats' => ['csv', 'xlsx', 'pdf'],
    'filters' => [
        ['id' => 'from', 'type' => 'date', 'label' => 'Desde'],
        ['id' => 'to', 'type' => 'date', 'label' => 'Hasta'],
    ],
];

$period = static function (array $filters): array {
    $from = trim((string) ($filters['from'] ?? date('Y-m-01')));
    $to = trim((string) ($filters['to'] ?? date('Y-m-d')));
    return [$from . ' 00:00:00', (new \DateTimeImmutable($to . ' 00:00:00'))->modify('+1 day')->format('Y-m-d H:i:s'), $from, $to];
};

$report_catalog->register(array_merge($common, [
    'id' => 'rrhh.altas_departamento',
    'group' => 'plantilla',
    'group_label' => 'Plantilla',
    'group_order' => 10,
    'order' => 10,
    'title' => 'Altas por departamento',
    'summary' => 'Nuevos empleados registrados en el periodo, agrupados por departamento.',
    'icon' => 'building-2',
    'permission' => 'rrhh_empleados.ver',
    'export_permission' => 'rrhh_empleados.ver',
    'columns' => [
        ['key' => 'department_name', 'label' => 'Departamento', 'type' => 'text'],
        ['key' => 'employees', 'label' => 'Altas', 'type' => 'integer'],
        ['key' => 'percentage', 'label' => '%', 'type' => 'percent'],
    ],
    'provider' => static function (\PDO $pdo, array $filters) use ($period): \App\Reports\ReportResult {
        [$fromDate, $toExclusive, $from, $to] = $period($filters);
        $statement = $pdo->prepare("SELECT COALESCE(NULLIF(TRIM(d.nombre), ''), 'Sin departamento') AS department_name, COUNT(*) AS employees FROM rrhh_empleados e LEFT JOIN rrhh_departamentos d ON d.id = e.departamento_id WHERE e.created_at >= :from_date AND e.created_at < :to_exclusive GROUP BY COALESCE(NULLIF(TRIM(d.nombre), ''), 'Sin departamento') ORDER BY employees DESC, department_name ASC");
        $statement->execute([':from_date' => $fromDate, ':to_exclusive' => $toExclusive]);
        $rawRows = $statement->fetchAll(\PDO::FETCH_ASSOC) ?: [];
        $total = array_sum(array_map(static fn (array $row): int => (int) ($row['employees'] ?? 0), $rawRows));
        $rows = [];
        $labels = [];
        $values = [];
        foreach ($rawRows as $rawRow) {
            $count = (int) ($rawRow['employees'] ?? 0);
            $label = (string) ($rawRow['department_name'] ?? 'Sin departamento');
            $rows[] = ['department_name' => $label, 'employees' => $count, 'percentage' => $total > 0 ? round(($count / $total) * 100, 1) : 0.0];
            $labels[] = $label;
            $values[] = $count;
        }
        return new \App\Reports\ReportResult(
            [
                ['key' => 'department_name', 'label' => 'Departamento', 'type' => 'text'],
                ['key' => 'employees', 'label' => 'Altas', 'type' => 'integer'],
                ['key' => 'percentage', 'label' => '%', 'type' => 'percent'],
            ],
            $rows,
            ['title' => 'Altas por departamento', 'from' => $from, 'to' => $to, 'generated_at' => date('c')],
            ['total' => $total],
            [['id' => 'rrhh_hires_department', 'type' => 'donut', 'height' => 320, 'labels' => $labels, 'values' => $values]]
        );
    },
]));

$report_catalog->register(array_merge($common, [
    'id' => 'rrhh.altas_contrato',
    'group' => 'plantilla',
    'group_label' => 'Plantilla',
    'group_order' => 10,
    'order' => 20,
    'title' => 'Altas por tipo de contrato',
    'summary' => 'Distribución de las incorporaciones del periodo según la modalidad contractual.',
    'icon' => 'file-signature',
    'permission' => 'rrhh_empleados.ver',
    'export_permission' => 'rrhh_empleados.ver',
    'columns' => [
        ['key' => 'contract_name', 'label' => 'Contrato', 'type' => 'text'],
        ['key' => 'employees', 'label' => 'Altas', 'type' => 'integer'],
        ['key' => 'percentage', 'label' => '%', 'type' => 'percent'],
    ],
    'provider' => static function (\PDO $pdo, array $filters) use ($period): \App\Reports\ReportResult {
        [$fromDate, $toExclusive, $from, $to] = $period($filters);
        $statement = $pdo->prepare("SELECT COALESCE(NULLIF(TRIM(tipo_contrato), ''), 'otro') AS contract_key, COUNT(*) AS employees FROM rrhh_empleados WHERE created_at >= :from_date AND created_at < :to_exclusive GROUP BY COALESCE(NULLIF(TRIM(tipo_contrato), ''), 'otro') ORDER BY employees DESC, contract_key ASC");
        $statement->execute([':from_date' => $fromDate, ':to_exclusive' => $toExclusive]);
        $labels = rrhh_tipos_contrato();
        $rawRows = $statement->fetchAll(\PDO::FETCH_ASSOC) ?: [];
        $total = array_sum(array_map(static fn (array $row): int => (int) ($row['employees'] ?? 0), $rawRows));
        $rows = [];
        $chartLabels = [];
        $chartValues = [];
        foreach ($rawRows as $rawRow) {
            $key = (string) ($rawRow['contract_key'] ?? 'otro');
            $count = (int) ($rawRow['employees'] ?? 0);
            $label = $labels[$key] ?? ucfirst(str_replace('_', ' ', $key));
            $rows[] = ['contract_name' => $label, 'employees' => $count, 'percentage' => $total > 0 ? round(($count / $total) * 100, 1) : 0.0];
            $chartLabels[] = $label;
            $chartValues[] = $count;
        }
        return new \App\Reports\ReportResult(
            [
                ['key' => 'contract_name', 'label' => 'Contrato', 'type' => 'text'],
                ['key' => 'employees', 'label' => 'Altas', 'type' => 'integer'],
                ['key' => 'percentage', 'label' => '%', 'type' => 'percent'],
            ],
            $rows,
            ['title' => 'Altas por tipo de contrato', 'from' => $from, 'to' => $to, 'generated_at' => date('c')],
            ['total' => $total],
            [['id' => 'rrhh_hires_contract', 'type' => 'donut', 'height' => 320, 'labels' => $chartLabels, 'values' => $chartValues]]
        );
    },
]));

$report_catalog->register(array_merge($common, [
    'id' => 'rrhh.ausencias_tipo',
    'group' => 'ausencias',
    'group_label' => 'Ausencias',
    'group_order' => 20,
    'order' => 10,
    'title' => 'Ausencias por tipo',
    'summary' => 'Solicitudes y días de ausencia que intersectan el periodo, agrupados por motivo.',
    'icon' => 'calendar-off',
    'permission' => 'rrhh_ausencias.ver',
    'export_permission' => 'rrhh_ausencias.ver',
    'columns' => [
        ['key' => 'absence_name', 'label' => 'Tipo', 'type' => 'text'],
        ['key' => 'requests', 'label' => 'Solicitudes', 'type' => 'integer'],
        ['key' => 'days', 'label' => 'Días', 'type' => 'decimal'],
    ],
    'provider' => static function (\PDO $pdo, array $filters) use ($period): \App\Reports\ReportResult {
        [, , $from, $to] = $period($filters);
        $statement = $pdo->prepare("SELECT COALESCE(NULLIF(TRIM(tipo), ''), 'otro') AS absence_key, COUNT(*) AS requests, COALESCE(SUM(dias_solicitados), 0) AS days FROM rrhh_ausencias WHERE fecha_inicio <= :to_date AND fecha_fin >= :from_date GROUP BY COALESCE(NULLIF(TRIM(tipo), ''), 'otro') ORDER BY days DESC, absence_key ASC");
        $statement->execute([':from_date' => $from, ':to_date' => $to]);
        $labels = rrhh_tipos_ausencia();
        $rawRows = $statement->fetchAll(\PDO::FETCH_ASSOC) ?: [];
        $rows = [];
        $chartLabels = [];
        $chartValues = [];
        foreach ($rawRows as $rawRow) {
            $key = (string) ($rawRow['absence_key'] ?? 'otro');
            $label = $labels[$key] ?? ucfirst(str_replace('_', ' ', $key));
            $days = (float) ($rawRow['days'] ?? 0);
            $rows[] = ['absence_name' => $label, 'requests' => (int) ($rawRow['requests'] ?? 0), 'days' => round($days, 1)];
            $chartLabels[] = $label;
            $chartValues[] = round($days, 1);
        }
        return new \App\Reports\ReportResult(
            [
                ['key' => 'absence_name', 'label' => 'Tipo', 'type' => 'text'],
                ['key' => 'requests', 'label' => 'Solicitudes', 'type' => 'integer'],
                ['key' => 'days', 'label' => 'Días', 'type' => 'decimal'],
            ],
            $rows,
            ['title' => 'Ausencias por tipo', 'from' => $from, 'to' => $to, 'generated_at' => date('c')],
            ['total' => array_sum(array_map(static fn (array $row): int => (int) ($row['requests'] ?? 0), $rows))],
            [['id' => 'rrhh_absences_type', 'type' => 'bar', 'height' => 320, 'labels' => $chartLabels, 'values' => $chartValues]]
        );
    },
]));

$report_catalog->register(array_merge($common, [
    'id' => 'rrhh.ausencias_estado',
    'group' => 'ausencias',
    'group_label' => 'Ausencias',
    'group_order' => 20,
    'order' => 20,
    'title' => 'Ausencias por estado',
    'summary' => 'Pendientes, aprobadas y rechazadas dentro del periodo consultado.',
    'icon' => 'clipboard-check',
    'permission' => 'rrhh_ausencias.ver',
    'export_permission' => 'rrhh_ausencias.ver',
    'columns' => [
        ['key' => 'status_name', 'label' => 'Estado', 'type' => 'text'],
        ['key' => 'requests', 'label' => 'Solicitudes', 'type' => 'integer'],
        ['key' => 'percentage', 'label' => '%', 'type' => 'percent'],
    ],
    'provider' => static function (\PDO $pdo, array $filters) use ($period): \App\Reports\ReportResult {
        [, , $from, $to] = $period($filters);
        $statement = $pdo->prepare("SELECT COALESCE(NULLIF(TRIM(estado), ''), 'pendiente') AS status_key, COUNT(*) AS requests FROM rrhh_ausencias WHERE fecha_inicio <= :to_date AND fecha_fin >= :from_date GROUP BY COALESCE(NULLIF(TRIM(estado), ''), 'pendiente') ORDER BY requests DESC, status_key ASC");
        $statement->execute([':from_date' => $from, ':to_date' => $to]);
        $labels = rrhh_estados_ausencia();
        $rawRows = $statement->fetchAll(\PDO::FETCH_ASSOC) ?: [];
        $total = array_sum(array_map(static fn (array $row): int => (int) ($row['requests'] ?? 0), $rawRows));
        $rows = [];
        $chartLabels = [];
        $chartValues = [];
        foreach ($rawRows as $rawRow) {
            $key = (string) ($rawRow['status_key'] ?? 'pendiente');
            $count = (int) ($rawRow['requests'] ?? 0);
            $label = $labels[$key] ?? ucfirst(str_replace('_', ' ', $key));
            $rows[] = ['status_name' => $label, 'requests' => $count, 'percentage' => $total > 0 ? round(($count / $total) * 100, 1) : 0.0];
            $chartLabels[] = $label;
            $chartValues[] = $count;
        }
        return new \App\Reports\ReportResult(
            [
                ['key' => 'status_name', 'label' => 'Estado', 'type' => 'text'],
                ['key' => 'requests', 'label' => 'Solicitudes', 'type' => 'integer'],
                ['key' => 'percentage', 'label' => '%', 'type' => 'percent'],
            ],
            $rows,
            ['title' => 'Ausencias por estado', 'from' => $from, 'to' => $to, 'generated_at' => date('c')],
            ['total' => $total],
            [['id' => 'rrhh_absences_status', 'type' => 'donut', 'height' => 320, 'labels' => $chartLabels, 'values' => $chartValues]]
        );
    },
]));

$report_catalog->register(array_merge($common, [
    'id' => 'rrhh.evaluaciones_departamento',
    'group' => 'desempeno',
    'group_label' => 'Desempeño',
    'group_order' => 30,
    'order' => 10,
    'title' => 'Evaluaciones por departamento',
    'summary' => 'Número y puntuación media de evaluaciones realizadas por departamento.',
    'icon' => 'star',
    'permission' => 'rrhh_evaluaciones.ver',
    'export_permission' => 'rrhh_evaluaciones.ver',
    'columns' => [
        ['key' => 'department_name', 'label' => 'Departamento', 'type' => 'text'],
        ['key' => 'evaluations', 'label' => 'Evaluaciones', 'type' => 'integer'],
        ['key' => 'average_score', 'label' => 'Media', 'type' => 'decimal'],
    ],
    'provider' => static function (\PDO $pdo, array $filters) use ($period): \App\Reports\ReportResult {
        [, , $from, $to] = $period($filters);
        $statement = $pdo->prepare("SELECT COALESCE(NULLIF(TRIM(d.nombre), ''), 'Sin departamento') AS department_name, COUNT(*) AS evaluations, COALESCE(AVG(ev.puntuacion), 0) AS average_score FROM rrhh_evaluaciones ev INNER JOIN rrhh_empleados e ON e.id = ev.empleado_id LEFT JOIN rrhh_departamentos d ON d.id = e.departamento_id WHERE ev.fecha >= :from_date AND ev.fecha <= :to_date GROUP BY COALESCE(NULLIF(TRIM(d.nombre), ''), 'Sin departamento') ORDER BY average_score DESC, department_name ASC");
        $statement->execute([':from_date' => $from, ':to_date' => $to]);
        $rawRows = $statement->fetchAll(\PDO::FETCH_ASSOC) ?: [];
        $rows = [];
        $chartLabels = [];
        $chartValues = [];
        foreach ($rawRows as $rawRow) {
            $label = (string) ($rawRow['department_name'] ?? 'Sin departamento');
            $score = round((float) ($rawRow['average_score'] ?? 0), 1);
            $rows[] = ['department_name' => $label, 'evaluations' => (int) ($rawRow['evaluations'] ?? 0), 'average_score' => $score];
            $chartLabels[] = $label;
            $chartValues[] = $score;
        }
        return new \App\Reports\ReportResult(
            [
                ['key' => 'department_name', 'label' => 'Departamento', 'type' => 'text'],
                ['key' => 'evaluations', 'label' => 'Evaluaciones', 'type' => 'integer'],
                ['key' => 'average_score', 'label' => 'Media', 'type' => 'decimal'],
            ],
            $rows,
            ['title' => 'Evaluaciones por departamento', 'from' => $from, 'to' => $to, 'generated_at' => date('c')],
            ['total' => array_sum(array_map(static fn (array $row): int => (int) ($row['evaluations'] ?? 0), $rows))],
            [['id' => 'rrhh_evaluations_department', 'type' => 'bar', 'height' => 320, 'labels' => $chartLabels, 'values' => $chartValues]]
        );
    },
]));
