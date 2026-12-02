<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/plan.php';

if (!isset($report_catalog) || !($report_catalog instanceof \App\Reports\ReportCatalog)) {
    return;
}

$report_catalog->register([
    'id' => 'proyectos.carga_equipo',
    'module' => 'proyectos',
    'section' => 'modulos',
    'section_label' => 'Módulos',
    'group' => 'proyectos',
    'group_label' => 'Proyectos',
    'title' => 'Carga del equipo',
    'summary' => 'Distribución de tareas, horas y carga relativa por persona en el periodo seleccionado.',
    'icon' => 'users-round',
    'order' => 10,
    'group_order' => 10,
    'permission' => 'proyectos_equipo.ver',
    'export_permission' => 'proyectos_equipo.ver',
    'formats' => ['csv', 'xlsx', 'pdf'],
    'filters' => [
        ['id' => 'from', 'type' => 'date', 'label' => 'Desde'],
        ['id' => 'to', 'type' => 'date', 'label' => 'Hasta'],
    ],
    'columns' => [
        ['key' => 'user_name', 'label' => 'Persona', 'type' => 'text'],
        ['key' => 'total', 'label' => 'Tareas', 'type' => 'integer'],
        ['key' => 'completed', 'label' => 'Completadas', 'type' => 'integer'],
        ['key' => 'pending', 'label' => 'Pendientes', 'type' => 'integer'],
        ['key' => 'overdue', 'label' => 'Vencidas', 'type' => 'integer'],
        ['key' => 'assigned_hours', 'label' => 'Horas asignadas', 'type' => 'hours'],
        ['key' => 'logged_hours', 'label' => 'Horas registradas', 'type' => 'hours'],
        ['key' => 'load_pct', 'label' => 'Carga', 'type' => 'percent'],
    ],
    'provider' => static function (\PDO $pdo, array $filters, ?\App\Reports\ReportDefinition $definition = null): \App\Reports\ReportResult {
        $from = trim((string) ($filters['from'] ?? ''));
        $to = trim((string) ($filters['to'] ?? ''));
        $rows = pj_carga_equipo($pdo, array_filter([
            'desde' => $from !== '' ? $from : null,
            'hasta' => $to !== '' ? $to : null,
        ]));
        $rows = array_values(array_filter($rows, static fn (array $row): bool => (int) ($row['total'] ?? 0) > 0 || (float) ($row['horas_registradas'] ?? 0) > 0));
        usort($rows, static fn (array $a, array $b): int => ((float) ($b['pct_carga'] ?? 0)) <=> ((float) ($a['pct_carga'] ?? 0)));

        $resultRows = [];
        $labels = [];
        $values = [];
        $totalTasks = 0;
        foreach ($rows as $row) {
            $userId = (int) ($row['user_id'] ?? 0);
            $userName = (string) ($row['nombre'] ?? ('Usuario #' . $userId));
            $totalTasks += (int) ($row['total'] ?? 0);
            $resultRows[] = [
                'user_name' => $userName,
                'total' => (int) ($row['total'] ?? 0),
                'completed' => (int) ($row['hechas'] ?? 0),
                'pending' => (int) ($row['pendientes'] ?? 0),
                'overdue' => (int) ($row['vencidas'] ?? 0),
                'assigned_hours' => round((float) ($row['horas_asignadas'] ?? 0), 1),
                'logged_hours' => round((float) ($row['horas_registradas'] ?? 0), 1),
                'load_pct' => round((float) ($row['pct_carga'] ?? 0), 1),
                'detail_url' => 'router.php?view=proyectos_equipo&persona=' . $userId
                    . ($from !== '' ? '&desde=' . urlencode($from) : '')
                    . ($to !== '' ? '&hasta=' . urlencode($to) : ''),
            ];
            $labels[] = $userName;
            $values[] = round((float) ($row['pct_carga'] ?? 0), 1);
        }

        return new \App\Reports\ReportResult(
            [
                ['key' => 'user_name', 'label' => 'Persona', 'type' => 'text'],
                ['key' => 'total', 'label' => 'Tareas', 'type' => 'integer'],
                ['key' => 'completed', 'label' => 'Completadas', 'type' => 'integer'],
                ['key' => 'pending', 'label' => 'Pendientes', 'type' => 'integer'],
                ['key' => 'overdue', 'label' => 'Vencidas', 'type' => 'integer'],
                ['key' => 'assigned_hours', 'label' => 'Horas asignadas', 'type' => 'hours'],
                ['key' => 'logged_hours', 'label' => 'Horas registradas', 'type' => 'hours'],
                ['key' => 'load_pct', 'label' => 'Carga', 'type' => 'percent'],
            ],
            $resultRows,
            [
                'title' => 'Carga del equipo',
                'from' => $from,
                'to' => $to,
                'generated_at' => date('c'),
            ],
            ['total' => $totalTasks],
            [[
                'id' => 'team_load',
                'type' => 'pie',
                'height' => 320,
                'labels' => $labels,
                'values' => $values,
            ]]
        );
    },
]);

$report_catalog->register([
    'id' => 'proyectos.proyectos_por_fase',
    'module' => 'proyectos',
    'section' => 'modulos',
    'section_label' => 'Módulos',
    'group' => 'proyectos',
    'group_label' => 'Proyectos',
    'title' => 'Proyectos por fase',
    'summary' => 'Listado de proyectos activos por fase, con avance, responsable y acceso al detalle.',
    'icon' => 'kanban-square',
    'order' => 20,
    'group_order' => 10,
    'permission' => 'proyectos_roadmap.ver',
    'export_permission' => 'proyectos_roadmap.ver',
    'formats' => ['csv', 'xlsx', 'pdf'],
    'filters' => [
        ['id' => 'from', 'type' => 'date', 'label' => 'Desde'],
        ['id' => 'to', 'type' => 'date', 'label' => 'Hasta'],
    ],
    'columns' => [
        ['key' => 'project_name', 'label' => 'Proyecto', 'type' => 'text'],
        ['key' => 'client_name', 'label' => 'Cliente', 'type' => 'text'],
        ['key' => 'phase_name', 'label' => 'Fase', 'type' => 'text'],
        ['key' => 'health_name', 'label' => 'Salud', 'type' => 'text'],
        ['key' => 'responsible_name', 'label' => 'Responsable', 'type' => 'text'],
        ['key' => 'progress', 'label' => 'Avance', 'type' => 'percent'],
        ['key' => 'date_range', 'label' => 'Fechas', 'type' => 'text'],
    ],
    'provider' => static function (\PDO $pdo, array $filters, ?\App\Reports\ReportDefinition $definition = null): \App\Reports\ReportResult {
        $from = trim((string) ($filters['from'] ?? date('Y-m-01')));
        $to = trim((string) ($filters['to'] ?? date('Y-m-d')));
        $toExclusive = (new \DateTimeImmutable($to . ' 00:00:00'))->modify('+1 day')->format('Y-m-d H:i:s');
        $statement = $pdo->prepare('
            SELECT id, nombre, cliente_nombre, fase, salud, responsable_user_id,
                   fecha_inicio, fecha_fin, created_at
            FROM pj_proyectos
            WHERE archivado = 0 AND created_at >= :from_date AND created_at < :to_exclusive
            ORDER BY created_at DESC, id DESC
        ');
        $statement->execute([':from_date' => $from . ' 00:00:00', ':to_exclusive' => $toExclusive]);
        $rawRows = $statement->fetchAll(\PDO::FETCH_ASSOC) ?: [];
        $users = [];
        try {
            foreach ($pdo->query('SELECT id, name FROM users')->fetchAll(\PDO::FETCH_ASSOC) as $user) {
                $users[(int) $user['id']] = (string) $user['name'];
            }
        } catch (\Throwable $e) {
            // El módulo puede renderizarse en preview sin la tabla core users.
        }
        $phaseLabels = function_exists('pj_fases') ? array_map(
            static fn (array $item): string => (string) ($item['label'] ?? ''),
            pj_fases()
        ) : [];
        $healthLabels = function_exists('pj_saludes') ? array_map(
            static fn (array $item): string => (string) ($item['label'] ?? ''),
            pj_saludes()
        ) : [];
        $rows = [];
        $labels = [];
        $values = [];
        $phaseCounts = [];
        foreach ($rawRows as $row) {
            $phaseSlug = trim((string) ($row['fase'] ?? '')) ?: 'sin_fase';
            $healthSlug = trim((string) ($row['salud'] ?? '')) ?: 'verde';
            $phaseLabel = $phaseLabels[$phaseSlug] ?? ucfirst(str_replace('_', ' ', $phaseSlug));
            $healthLabel = $healthLabels[$healthSlug] ?? ucfirst(str_replace('_', ' ', $healthSlug));
            $projectId = (int) ($row['id'] ?? 0);
            $progress = function_exists('pj_avance_proyecto') ? pj_avance_proyecto($pdo, $projectId) : 0;
            $start = trim((string) ($row['fecha_inicio'] ?? ''));
            $end = trim((string) ($row['fecha_fin'] ?? ''));
            $rows[] = [
                'project_name' => (string) ($row['nombre'] ?? ('Proyecto #' . $projectId)),
                'client_name' => trim((string) ($row['cliente_nombre'] ?? '')) ?: 'Sin cliente',
                'phase_name' => $phaseLabel,
                'health_name' => $healthLabel,
                'responsible_name' => $users[(int) ($row['responsable_user_id'] ?? 0)]
                    ?? ((int) ($row['responsable_user_id'] ?? 0) > 0 ? 'Usuario #' . (int) $row['responsable_user_id'] : 'Sin responsable'),
                'progress' => $progress,
                'date_range' => $start !== '' || $end !== '' ? ($start !== '' ? $start : '—') . ' → ' . ($end !== '' ? $end : '—') : 'Sin fechas',
                'detail_url' => 'router.php?view=proyectos_detalle&id=' . $projectId,
            ];
            $phaseCounts[$phaseLabel] = ($phaseCounts[$phaseLabel] ?? 0) + 1;
        }
        foreach ($phaseCounts as $label => $count) {
            $labels[] = $label;
            $values[] = $count;
        }
        return new \App\Reports\ReportResult(
            [
                ['key' => 'project_name', 'label' => 'Proyecto', 'type' => 'text'],
                ['key' => 'client_name', 'label' => 'Cliente', 'type' => 'text'],
                ['key' => 'phase_name', 'label' => 'Fase', 'type' => 'text'],
                ['key' => 'health_name', 'label' => 'Salud', 'type' => 'text'],
                ['key' => 'responsible_name', 'label' => 'Responsable', 'type' => 'text'],
                ['key' => 'progress', 'label' => 'Avance', 'type' => 'percent'],
                ['key' => 'date_range', 'label' => 'Fechas', 'type' => 'text'],
            ],
            $rows,
            ['title' => 'Proyectos por fase', 'from' => $from, 'to' => $to, 'generated_at' => date('c')],
            ['total' => count($rows)],
            [['id' => 'project_phases', 'type' => 'donut', 'height' => 300, 'labels' => $labels, 'values' => $values]]
        );
    },
]);

$report_catalog->register([
    'id' => 'proyectos.horas_registradas',
    'module' => 'proyectos',
    'section' => 'modulos',
    'section_label' => 'Módulos',
    'group' => 'proyectos',
    'group_label' => 'Proyectos',
    'title' => 'Horas registradas',
    'summary' => 'Detalle del timesheet por fecha, proyecto, tarea, persona y observación.',
    'icon' => 'clock-3',
    'order' => 30,
    'group_order' => 10,
    'permission' => 'proyectos_equipo.ver',
    'export_permission' => 'proyectos_equipo.ver',
    'formats' => ['csv', 'xlsx', 'pdf'],
    'filters' => [
        ['id' => 'from', 'type' => 'date', 'label' => 'Desde'],
        ['id' => 'to', 'type' => 'date', 'label' => 'Hasta'],
    ],
    'columns' => [
        ['key' => 'date', 'label' => 'Fecha', 'type' => 'date'],
        ['key' => 'project_name', 'label' => 'Proyecto', 'type' => 'text'],
        ['key' => 'task_name', 'label' => 'Tarea', 'type' => 'text'],
        ['key' => 'user_name', 'label' => 'Persona', 'type' => 'text'],
        ['key' => 'hours', 'label' => 'Horas', 'type' => 'hours'],
        ['key' => 'origin', 'label' => 'Origen', 'type' => 'text'],
        ['key' => 'note', 'label' => 'Nota', 'type' => 'text'],
    ],
    'provider' => static function (\PDO $pdo, array $filters, ?\App\Reports\ReportDefinition $definition = null): \App\Reports\ReportResult {
        $from = trim((string) ($filters['from'] ?? ''));
        $to = trim((string) ($filters['to'] ?? ''));
        $where = ['p.archivado = 0'];
        $params = [];
        if ($from !== '') {
            $where[] = 'h.fecha >= :from_date';
            $params[':from_date'] = $from;
        }
        if ($to !== '') {
            $where[] = 'h.fecha <= :to_date';
            $params[':to_date'] = $to;
        }
        $statement = $pdo->prepare(
            'SELECT h.id, h.proyecto_id, h.tarea_id, h.user_id, h.fecha, h.horas, h.nota, h.origen,
                    p.nombre AS proyecto_nombre, p.cliente_nombre, t.titulo AS tarea_titulo
               FROM pj_horas h
               JOIN pj_proyectos p ON p.id = h.proyecto_id
               LEFT JOIN pj_tareas t ON t.id = h.tarea_id
              WHERE ' . implode(' AND ', $where) . '
              ORDER BY h.fecha DESC, h.id DESC'
        );
        $statement->execute($params);
        $users = [];
        try {
            foreach ($pdo->query('SELECT id, name FROM users')->fetchAll(\PDO::FETCH_ASSOC) as $user) {
                $users[(int) $user['id']] = (string) $user['name'];
            }
        } catch (\Throwable $e) {
            // Fallback honesto para previews sin tabla de usuarios.
        }
        $rows = [];
        $byUser = [];
        $totalHours = 0.0;
        foreach ($statement->fetchAll(\PDO::FETCH_ASSOC) ?: [] as $row) {
            $userId = (int) ($row['user_id'] ?? 0);
            $projectId = (int) ($row['proyecto_id'] ?? 0);
            $hours = round((float) ($row['horas'] ?? 0), 2);
            $userName = $users[$userId] ?? ($userId > 0 ? 'Usuario #' . $userId : 'Sin persona');
            $totalHours += $hours;
            $byUser[$userName] = ($byUser[$userName] ?? 0) + $hours;
            $rows[] = [
                'date' => (string) ($row['fecha'] ?? ''),
                'project_name' => (string) ($row['proyecto_nombre'] ?? ('Proyecto #' . $projectId)),
                'task_name' => trim((string) ($row['tarea_titulo'] ?? '')) ?: 'Sin tarea',
                'user_name' => $userName,
                'hours' => $hours,
                'origin' => trim((string) ($row['origen'] ?? 'manual')) === 'cronometro' ? 'Cronómetro' : 'Manual',
                'note' => trim((string) ($row['nota'] ?? '')) ?: '—',
                'detail_url' => 'router.php?view=proyectos_detalle&id=' . $projectId . '&tab=horas',
            ];
        }
        arsort($byUser);
        return new \App\Reports\ReportResult(
            [
                ['key' => 'date', 'label' => 'Fecha', 'type' => 'date'],
                ['key' => 'project_name', 'label' => 'Proyecto', 'type' => 'text'],
                ['key' => 'task_name', 'label' => 'Tarea', 'type' => 'text'],
                ['key' => 'user_name', 'label' => 'Persona', 'type' => 'text'],
                ['key' => 'hours', 'label' => 'Horas', 'type' => 'hours'],
                ['key' => 'origin', 'label' => 'Origen', 'type' => 'text'],
                ['key' => 'note', 'label' => 'Nota', 'type' => 'text'],
            ],
            $rows,
            ['title' => 'Horas registradas', 'from' => $from, 'to' => $to, 'generated_at' => date('c')],
            ['total' => count($rows), 'hours' => round($totalHours, 2)],
            [[
                'id' => 'logged_hours_by_user',
                'type' => 'bar',
                'height' => 300,
                'labels' => array_keys($byUser),
                'values' => array_map(static fn (float $value): float => round($value, 2), array_values($byUser)),
            ]]
        );
    },
]);
