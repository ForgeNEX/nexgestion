<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/dashboard/stats.php - Lógica para estadísticas del dashboard

/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';

if (!function_exists('dashboard_parse_ts')) {
    function dashboard_parse_ts(?string $value): ?int
    {
        $raw = trim((string) $value);
        if ($raw === '') {
            return null;
        }
        $ts = strtotime($raw);
        return $ts === false ? null : $ts;
    }
}

if (!function_exists('dashboard_norm_status')) {
    function dashboard_norm_status(?string $value): string
    {
        return strtolower(trim((string) $value));
    }
}

if (!function_exists('dashboard_is_contacted')) {
    function dashboard_is_contacted(string $status): bool
    {
        return in_array($status, ['contactado', 'contacted', 'en_contacto', 'calificado', 'qualified', 'convertido', 'converted'], true);
    }
}

if (!function_exists('dashboard_is_qualified')) {
    function dashboard_is_qualified(string $status): bool
    {
        return in_array($status, ['calificado', 'qualified', 'convertido', 'converted'], true);
    }
}

if (!function_exists('dashboard_is_converted')) {
    function dashboard_is_converted(string $status, int $convertedClientId, ?string $convertedAt): bool
    {
        if (in_array($status, ['convertido', 'converted'], true)) {
            return true;
        }
        if ($convertedClientId > 0) {
            return true;
        }
        return trim((string) $convertedAt) !== '';
    }
}

if (!function_exists('dashboard_pct')) {
    function dashboard_pct(int $numerator, int $denominator): float
    {
        if ($denominator <= 0) {
            return 0.0;
        }
        return round(($numerator / $denominator) * 100, 1);
    }
}

if (!function_exists('dashboard_is_task_completed')) {
    function dashboard_is_task_completed(?string $status): bool
    {
        $s = strtolower(trim((string) $status));
        if ($s === '') {
            return false;
        }
        return in_array($s, ['realizada', 'completada', 'completed', 'done', 'closed'], true);
    }
}

if (!function_exists('dashboard_table_exists')) {
    function dashboard_table_exists(PDO $pdo, string $table): bool
    {
        $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        return table_exists($pdo, $driver, $table);
    }
}

if (!function_exists('dashboard_column_exists')) {
    function dashboard_column_exists(PDO $pdo, string $table, string $column): bool
    {
        $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        return column_exists($pdo, $driver, $table, $column);
    }
}

if (!function_exists('dashboard_decode_json_assoc')) {
    function dashboard_decode_json_assoc(?string $raw): array
    {
        $raw = trim((string) $raw);
        if ($raw === '') {
            return [];
        }
        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable $e) {
            return [];
        }
        return is_array($decoded) ? $decoded : [];
    }
}

$dashboardStatsCacheKey = 'dashboard:stats:v6';
if (function_exists('app_cache')) {
    try {
        $cachedDashboardStats = app_cache()->get($dashboardStatsCacheKey);
        if (is_array($cachedDashboardStats) && isset($cachedDashboardStats['total_clients'], $cachedDashboardStats['funnel_total'], $cachedDashboardStats['lead_evolution_12w'])) {
            return $cachedDashboardStats;
        }
    } catch (Throwable $e) {
        // El dashboard conserva su cálculo normal si la caché no está disponible.
    }
}

try {
    $nowTs = time();
    $todayDate = date('Y-m-d', $nowTs);
    $todayStartTs = strtotime($todayDate . ' 00:00:00');
    $todayEndTs = strtotime($todayDate . ' 23:59:59');
    $monthStartTs = strtotime(date('Y-m-01 00:00:00', $nowTs));
    $nextMonthStartTs = strtotime('+1 month', $monthStartTs);
    $sevenDaysAgoTs = strtotime('-7 days', $nowTs);
    $thirtyDaysAgoTs = strtotime('-30 days', $nowTs);

    $total_users = (int) $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
    $total_groups = (int) $pdo->query("SELECT COUNT(*) FROM groups")->fetchColumn();
    $total_clients = (int) $pdo->query("SELECT COUNT(*) FROM clients")->fetchColumn();
    $total_prospects = (int) $pdo->query("SELECT COUNT(*) FROM prospects")->fetchColumn();
    $completedTaskSql = "LOWER(TRIM(COALESCE(status, 'pendiente'))) NOT IN ('realizada', 'completada', 'completed', 'done', 'closed')";
    $stmtPendingTasks = $pdo->query("SELECT COUNT(*) FROM tasks WHERE {$completedTaskSql}");
    $pending_tasks = (int) ($stmtPendingTasks ? $stmtPendingTasks->fetchColumn() : 0);

    $stmtRecentProspects = $pdo->prepare('SELECT COUNT(*) FROM prospects WHERE created_at >= :since');
    $stmtRecentProspects->execute([':since' => date('Y-m-d H:i:s', $sevenDaysAgoTs)]);
    $prospects_new_7d = (int) $stmtRecentProspects->fetchColumn();

    $stmtConversions = $pdo->prepare('SELECT COUNT(*) FROM prospects WHERE converted_at >= :start_at AND converted_at < :end_at');
    $stmtConversions->execute([
        ':start_at' => date('Y-m-d H:i:s', $monthStartTs),
        ':end_at' => date('Y-m-d H:i:s', $nextMonthStartTs),
    ]);
    $conversions_month = (int) $stmtConversions->fetchColumn();

    $stmtTaskCounters = $pdo->prepare("
        SELECT
            COALESCE(SUM(CASE WHEN due_at < :today_start_overdue THEN 1 ELSE 0 END), 0) AS overdue,
            COALESCE(SUM(CASE WHEN due_at >= :today_start_today AND due_at < :tomorrow_start THEN 1 ELSE 0 END), 0) AS today
        FROM tasks
        WHERE due_at IS NOT NULL AND {$completedTaskSql}
    ");
    $stmtTaskCounters->execute([
        ':today_start_overdue' => date('Y-m-d H:i:s', $todayStartTs),
        ':today_start_today' => date('Y-m-d H:i:s', $todayStartTs),
        ':tomorrow_start' => date('Y-m-d H:i:s', $todayEndTs + 1),
    ]);
    $taskCounters = $stmtTaskCounters->fetch(PDO::FETCH_ASSOC) ?: [];
    $tasks_overdue = (int) ($taskCounters['overdue'] ?? 0);
    $tasks_today = (int) ($taskCounters['today'] ?? 0);

    $stmtUpcomingTasks = $pdo->prepare("
        SELECT id, title, due_at, priority
        FROM tasks
        WHERE due_at >= :now_at AND {$completedTaskSql}
        ORDER BY due_at ASC
        LIMIT 6
    ");
    $stmtUpcomingTasks->execute([':now_at' => date('Y-m-d H:i:s', $nowTs)]);
    $upcoming_tasks = array_map(static function (array $row): array {
        $dueTs = dashboard_parse_ts((string) ($row['due_at'] ?? ''));
        return [
            'id' => (int) ($row['id'] ?? 0),
            'title' => (string) ($row['title'] ?? 'Tarea'),
            'due_at' => $dueTs !== null ? date('d/m/Y H:i', $dueTs) : 'Sin fecha',
            'priority' => (string) ($row['priority'] ?? 'media'),
        ];
    }, $stmtUpcomingTasks->fetchAll(PDO::FETCH_ASSOC) ?: []);

    // La bandeja de inicio prioriza qué atender, no el orden de creación:
    // vencidas, hoy, próximas y finalmente las tareas sin fecha. El widget
    // histórico "Próximas tareas" conserva su contrato y su consulta propia.
    $stmtRecentTasks = $pdo->prepare("
        SELECT id, title, due_at, priority, updated_at
        FROM tasks
        WHERE {$completedTaskSql}
        ORDER BY
            CASE
                WHEN due_at IS NULL THEN 3
                WHEN due_at < :today_start THEN 0
                WHEN due_at < :tomorrow_start THEN 1
                ELSE 2
            END ASC,
            due_at ASC,
            updated_at DESC,
            id DESC
        LIMIT 6
    ");
    $stmtRecentTasks->execute([
        ':today_start' => date('Y-m-d H:i:s', $todayStartTs),
        ':tomorrow_start' => date('Y-m-d H:i:s', $todayEndTs + 1),
    ]);
    $recent_tasks = array_map(static function (array $row) use ($todayStartTs, $todayEndTs): array {
        $dueTs = dashboard_parse_ts((string) ($row['due_at'] ?? ''));
        $dueLabel = 'Sin fecha';
        if ($dueTs !== null) {
            $dueLabel = $dueTs < $todayStartTs
                ? 'Vencida · ' . date('d/m/Y H:i', $dueTs)
                : ($dueTs <= $todayEndTs ? 'Hoy · ' . date('H:i', $dueTs) : date('d/m/Y H:i', $dueTs));
        }
        return [
            'id' => (int) ($row['id'] ?? 0),
            'title' => (string) ($row['title'] ?? 'Tarea'),
            'due_at' => $dueLabel,
            // La fecha es una condición operativa que ya calcula esta consulta:
            // la vista sólo la presenta, sin reinterpretar el texto localizado.
            'due_tone' => $dueTs === null
                ? 'neutral'
                : ($dueTs < $todayStartTs ? 'danger' : ($dueTs <= $todayEndTs ? 'warning' : 'neutral')),
            'priority' => (string) ($row['priority'] ?? 'media'),
        ];
    }, $stmtRecentTasks->fetchAll(PDO::FETCH_ASSOC) ?: []);

    $recent_leads = [];
    $leadAvatarColumnsReady = dashboard_column_exists($pdo, 'prospects', 'avatar_style')
        && dashboard_column_exists($pdo, 'prospects', 'avatar_seed')
        && dashboard_column_exists($pdo, 'prospects', 'avatar_media_id');
    $leadAvatarSelect = $leadAvatarColumnsReady ? ', avatar_style, avatar_seed, avatar_media_id' : '';
    $stmtLeads = $pdo->prepare("
        SELECT id, name, source, created_at{$leadAvatarSelect}
        FROM prospects
        ORDER BY created_at DESC, id DESC
        LIMIT 10
    ");
    $stmtLeads->execute();
    foreach ($stmtLeads->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $createdTs = dashboard_parse_ts($row['created_at'] ?? null);
        $recent_leads[] = [
            'id' => (int) ($row['id'] ?? 0),
            'name' => (string) ($row['name'] ?? 'Prospecto'),
            'source' => (string) ($row['source'] ?? ''),
            'created_at' => $createdTs !== null ? date('d/m/Y H:i', $createdTs) : 'Sin fecha',
            'created_at_raw' => (string) ($row['created_at'] ?? ''),
            'avatar_style' => (string) ($row['avatar_style'] ?? ''),
            'avatar_seed' => (string) ($row['avatar_seed'] ?? ''),
            'avatar_media_id' => (int) ($row['avatar_media_id'] ?? 0),
        ];
    }

    $funnel_total = [
        'new_leads' => 0,
        'contacted' => 0,
        'qualified' => 0,
        'converted' => 0,
    ];
    $funnel_30d = [
        'new_leads' => 0,
        'contacted' => 0,
        'qualified' => 0,
        'converted' => 0,
    ];
    $lead_evolution_12w = [];
    $leadEvolutionFirstWeekTs = strtotime('monday this week 00:00:00', $nowTs);
    if ($leadEvolutionFirstWeekTs === false) {
        $leadEvolutionFirstWeekTs = strtotime($todayDate . ' 00:00:00');
    }
    for ($weekOffset = 11; $weekOffset >= 0; $weekOffset--) {
        $weekStartTs = strtotime('-' . $weekOffset . ' weeks', $leadEvolutionFirstWeekTs);
        if ($weekStartTs === false) {
            continue;
        }
        $weekKey = date('Y-m-d', $weekStartTs);
        $lead_evolution_12w[$weekKey] = [
            'week' => $weekKey,
            'label' => date('d/m', $weekStartTs),
            'leads' => 0,
            'converted' => 0,
        ];
    }

    $stmtFunnel = $pdo->prepare("
        SELECT status, created_at, converted_at, converted_client_id
        FROM prospects
    ");
    $stmtFunnel->execute();
    foreach ($stmtFunnel->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $status = dashboard_norm_status($row['status'] ?? '');
        $createdTs = dashboard_parse_ts($row['created_at'] ?? null);
        $convertedClientId = (int) ($row['converted_client_id'] ?? 0);
        $convertedAt = (string) ($row['converted_at'] ?? '');

        $isContacted = dashboard_is_contacted($status);
        $isQualified = dashboard_is_qualified($status);
        $isConverted = dashboard_is_converted($status, $convertedClientId, $convertedAt);
        $convertedTs = dashboard_parse_ts($convertedAt);

        if ($createdTs !== null) {
            $createdWeekTs = strtotime('monday this week 00:00:00', $createdTs);
            $createdWeekKey = $createdWeekTs !== false ? date('Y-m-d', $createdWeekTs) : '';
            if ($createdWeekKey !== '' && isset($lead_evolution_12w[$createdWeekKey])) {
                $lead_evolution_12w[$createdWeekKey]['leads']++;
            }
        }
        if ($isConverted && $convertedTs !== null) {
            $convertedWeekTs = strtotime('monday this week 00:00:00', $convertedTs);
            $convertedWeekKey = $convertedWeekTs !== false ? date('Y-m-d', $convertedWeekTs) : '';
            if ($convertedWeekKey !== '' && isset($lead_evolution_12w[$convertedWeekKey])) {
                $lead_evolution_12w[$convertedWeekKey]['converted']++;
            }
        }

        $funnel_total['new_leads']++;
        if ($isContacted) {
            $funnel_total['contacted']++;
        }
        if ($isQualified) {
            $funnel_total['qualified']++;
        }
        if ($isConverted) {
            $funnel_total['converted']++;
        }

        if ($createdTs !== null && $createdTs >= $thirtyDaysAgoTs) {
            $funnel_30d['new_leads']++;
            if ($isContacted) {
                $funnel_30d['contacted']++;
            }
            if ($isQualified) {
                $funnel_30d['qualified']++;
            }
            if ($isConverted) {
                $funnel_30d['converted']++;
            }
        }
    }

    $conversion_rate_total = dashboard_pct($funnel_total['converted'], $funnel_total['new_leads']);
    $conversion_rate_30d = dashboard_pct($funnel_30d['converted'], $funnel_30d['new_leads']);
    $lead_evolution_12w = array_values($lead_evolution_12w);

    $user_workload = [];
    $weekStartTs = strtotime('monday this week 00:00:00', $nowTs);
    if ($weekStartTs === false) {
        $weekStartTs = strtotime(date('Y-m-d 00:00:00', $nowTs));
    }
    $weekEndTs = strtotime('+7 days', $weekStartTs);

    if (dashboard_table_exists($pdo, 'task_assignments')) {
        $stmtWorkload = $pdo->prepare("
            SELECT
                u.id AS user_id,
                u.name AS user_name,
                t.status,
                t.due_at,
                t.updated_at
            FROM users u
            LEFT JOIN task_assignments ta ON ta.user_id = u.id
            LEFT JOIN tasks t ON t.id = ta.task_id
            ORDER BY u.name ASC
        ");
    } else {
        $stmtWorkload = $pdo->prepare("
            SELECT
                u.id AS user_id,
                u.name AS user_name,
                t.status,
                t.due_at,
                t.updated_at
            FROM users u
            LEFT JOIN tasks t ON t.created_by_user_id = u.id
            ORDER BY u.name ASC
        ");
    }
    $stmtWorkload->execute();
    foreach ($stmtWorkload->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $userId = (int) ($row['user_id'] ?? 0);
        if ($userId <= 0) {
            continue;
        }
        if (!isset($user_workload[$userId])) {
            $user_workload[$userId] = [
                'user_id' => $userId,
                'user_name' => (string) ($row['user_name'] ?? ('Usuario #' . $userId)),
                'pending' => 0,
                'overdue' => 0,
                'completed_week' => 0,
            ];
        }

        $status = dashboard_norm_status((string) ($row['status'] ?? ''));
        if ($status === '') {
            continue;
        }
        $isCompleted = dashboard_is_task_completed($status);

        if (!$isCompleted) {
            $user_workload[$userId]['pending']++;
            $dueTs = dashboard_parse_ts((string) ($row['due_at'] ?? ''));
            if ($dueTs !== null && $dueTs < $todayStartTs) {
                $user_workload[$userId]['overdue']++;
            }
        } else {
            $updatedTs = dashboard_parse_ts((string) ($row['updated_at'] ?? ''));
            if ($updatedTs !== null && $updatedTs >= $weekStartTs && $updatedTs < $weekEndTs) {
                $user_workload[$userId]['completed_week']++;
            }
        }
    }
    $user_workload = array_values($user_workload);
    usort($user_workload, static function (array $a, array $b): int {
        if ($a['overdue'] !== $b['overdue']) {
            return $b['overdue'] <=> $a['overdue'];
        }
        if ($a['pending'] !== $b['pending']) {
            return $b['pending'] <=> $a['pending'];
        }
        return strcmp((string) ($a['user_name'] ?? ''), (string) ($b['user_name'] ?? ''));
    });

    $lead_response_daily_30d = [];
    for ($i = 29; $i >= 0; $i--) {
        $dayTs = strtotime('-' . $i . ' days', $nowTs);
        if ($dayTs === false) {
            continue;
        }
        $dateKey = date('Y-m-d', $dayTs);
        $lead_response_daily_30d[$dateKey] = [
            'date' => $dateKey,
            'sum_hours' => 0.0,
            'samples' => 0,
            'avg_hours' => 0.0,
        ];
    }

    $lead_response_avg_hours_30d = 0.0;
    $lead_response_samples_30d = 0;
    $health_ops = [
        'worker_status' => 'unknown',
        'worker_errors' => 0,
        'worker_processed' => 0,
        'worker_backlog' => 0,
        'worker_last_run' => null,
        'clients_total' => 0,
        'clients_low_health' => 0,
        'health_avg' => 0.0,
    ];
    $conversion_attribution = [
        'total' => 0,
        'avg_days' => 0.0,
        'revenue_total_cents' => 0,
        'by_source' => [],
    ];

    if (dashboard_table_exists($pdo, 'core_audit_log')) {
        $prospectCreated = [];
        $prospectCreatedStatus = [];
        $prospectConvertedAt = [];

        $stmtProspectTimeline = $pdo->prepare("
            SELECT id, created_at, status, converted_at
            FROM prospects
            WHERE created_at IS NOT NULL
        ");
        $stmtProspectTimeline->execute();
        foreach ($stmtProspectTimeline->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $prospectId = (int) ($row['id'] ?? 0);
            if ($prospectId <= 0) {
                continue;
            }
            $createdTs = dashboard_parse_ts((string) ($row['created_at'] ?? ''));
            if ($createdTs === null) {
                continue;
            }
            $prospectCreated[$prospectId] = $createdTs;
            $prospectCreatedStatus[$prospectId] = dashboard_norm_status((string) ($row['status'] ?? ''));
            $prospectConvertedAt[$prospectId] = dashboard_parse_ts((string) ($row['converted_at'] ?? ''));
        }

        $firstStageUpdateTs = [];
        if ($prospectCreated !== []) {
            $stmtAudit = $pdo->prepare("
                SELECT resource_id, metadata, created_at
                FROM core_audit_log
                WHERE resource_type = 'prospectos'
                  AND event_name = 'prospectos.update'
                ORDER BY created_at ASC
            ");
            $stmtAudit->execute();
            foreach ($stmtAudit->fetchAll(PDO::FETCH_ASSOC) as $auditRow) {
                $resourceIdRaw = trim((string) ($auditRow['resource_id'] ?? ''));
                if ($resourceIdRaw === '' || !ctype_digit($resourceIdRaw)) {
                    continue;
                }
                $prospectId = (int) $resourceIdRaw;
                if ($prospectId <= 0 || isset($firstStageUpdateTs[$prospectId])) {
                    continue;
                }
                $createdTs = $prospectCreated[$prospectId] ?? null;
                if ($createdTs === null) {
                    continue;
                }
                $auditTs = dashboard_parse_ts((string) ($auditRow['created_at'] ?? ''));
                if ($auditTs === null || $auditTs <= $createdTs) {
                    continue;
                }

                $metadata = dashboard_decode_json_assoc((string) ($auditRow['metadata'] ?? ''));
                $payload = is_array($metadata['payload'] ?? null) ? $metadata['payload'] : [];
                if (!array_key_exists('status', $payload)) {
                    continue;
                }
                $firstStageUpdateTs[$prospectId] = $auditTs;
            }
        }

        foreach ($prospectCreated as $prospectId => $createdTs) {
            if ($createdTs < $thirtyDaysAgoTs) {
                continue;
            }

            $firstUpdate = $firstStageUpdateTs[$prospectId] ?? null;
            $convertedTs = $prospectConvertedAt[$prospectId] ?? null;
            if ($firstUpdate === null && $convertedTs !== null && $convertedTs > $createdTs) {
                $firstUpdate = $convertedTs;
            } elseif ($firstUpdate !== null && $convertedTs !== null && $convertedTs > $createdTs && $convertedTs < $firstUpdate) {
                $firstUpdate = $convertedTs;
            }

            if ($firstUpdate === null || $firstUpdate <= $createdTs) {
                continue;
            }

            $hours = ($firstUpdate - $createdTs) / 3600;
            if ($hours < 0) {
                continue;
            }

            $dateKey = date('Y-m-d', $createdTs);
            if (!isset($lead_response_daily_30d[$dateKey])) {
                continue;
            }
            $lead_response_daily_30d[$dateKey]['sum_hours'] += $hours;
            $lead_response_daily_30d[$dateKey]['samples']++;
            $lead_response_samples_30d++;
        }

        $sumAll = 0.0;
        foreach ($lead_response_daily_30d as $dateKey => $bucket) {
            $samples = (int) ($bucket['samples'] ?? 0);
            if ($samples > 0) {
                $avg = ((float) ($bucket['sum_hours'] ?? 0.0)) / $samples;
                $lead_response_daily_30d[$dateKey]['avg_hours'] = round($avg, 2);
                $sumAll += (float) ($bucket['sum_hours'] ?? 0.0);
            } else {
                $lead_response_daily_30d[$dateKey]['avg_hours'] = 0.0;
            }
            unset($lead_response_daily_30d[$dateKey]['sum_hours']);
        }

        if ($lead_response_samples_30d > 0) {
            $lead_response_avg_hours_30d = round($sumAll / $lead_response_samples_30d, 2);
        }
    } else {
        $lead_response_daily_30d = [];
        for ($i = 29; $i >= 0; $i--) {
            $dayTs = strtotime('-' . $i . ' days', $nowTs);
            if ($dayTs === false) {
                continue;
            }
            $dateKey = date('Y-m-d', $dayTs);
            $lead_response_daily_30d[] = [
                'date' => $dateKey,
                'avg_hours' => 0.0,
                'samples' => 0,
            ];
        }
    }

    if (array_keys($lead_response_daily_30d) !== range(0, max(0, count($lead_response_daily_30d) - 1))) {
        $lead_response_daily_30d = array_values($lead_response_daily_30d);
    }

    if (dashboard_table_exists($pdo, 'job_monitor_snapshots')) {
        $usesLegacyJobMonitorColumns = dashboard_column_exists($pdo, 'job_monitor_snapshots', 'status');
        $stmtJobMonitor = $pdo->prepare($usesLegacyJobMonitorColumns
            ? "
                SELECT status, errors_count, processed_count, backlog, created_at
                FROM job_monitor_snapshots
                ORDER BY id DESC
                LIMIT 1
            "
            : "
                SELECT queue, pending_jobs, failed_jobs, processed_jobs_cycle, created_at
                FROM job_monitor_snapshots
                ORDER BY id DESC
                LIMIT 1
            ");
        $stmtJobMonitor->execute();
        $jobRow = $stmtJobMonitor->fetch(PDO::FETCH_ASSOC) ?: [];
        if (!empty($jobRow)) {
            $health_ops['worker_status'] = $usesLegacyJobMonitorColumns
                ? (string) ($jobRow['status'] ?? 'unknown')
                : ((int) ($jobRow['failed_jobs'] ?? 0) > 0 ? 'warning' : 'ok');
            $health_ops['worker_errors'] = $usesLegacyJobMonitorColumns
                ? (int) ($jobRow['errors_count'] ?? 0)
                : (int) ($jobRow['failed_jobs'] ?? 0);
            $health_ops['worker_processed'] = $usesLegacyJobMonitorColumns
                ? (int) ($jobRow['processed_count'] ?? 0)
                : (int) ($jobRow['processed_jobs_cycle'] ?? 0);
            $health_ops['worker_backlog'] = $usesLegacyJobMonitorColumns
                ? (int) ($jobRow['backlog'] ?? 0)
                : (int) ($jobRow['pending_jobs'] ?? 0);
            $lastRunRaw = trim((string) ($jobRow['created_at'] ?? ''));
            $health_ops['worker_last_run'] = $lastRunRaw !== '' ? $lastRunRaw : null;
        }
    }

    if (dashboard_table_exists($pdo, 'client_health_snapshots')) {
        $stmtHealthAgg = $pdo->prepare("
            SELECT
                COUNT(*) AS total_clients,
                COALESCE(AVG(score), 0) AS avg_score,
                SUM(CASE WHEN score < 50 THEN 1 ELSE 0 END) AS low_health_count
            FROM client_health_snapshots
        ");
        $stmtHealthAgg->execute();
        $healthRow = $stmtHealthAgg->fetch(PDO::FETCH_ASSOC) ?: [];
        if (!empty($healthRow)) {
            $health_ops['clients_total'] = (int) ($healthRow['total_clients'] ?? 0);
            $health_ops['clients_low_health'] = (int) ($healthRow['low_health_count'] ?? 0);
            $health_ops['health_avg'] = round((float) ($healthRow['avg_score'] ?? 0.0), 1);
        }
    }

    if (dashboard_table_exists($pdo, 'core_conversion_logs')) {
        $hasPaymentOrders = dashboard_table_exists($pdo, 'payment_orders');
        $hasClients = dashboard_table_exists($pdo, 'clients');
        if ($hasPaymentOrders && $hasClients) {
            $stmtConversion = $pdo->prepare("
                SELECT
                    ccl.source_type,
                    COUNT(*) AS total,
                    COALESCE(AVG(ccl.days_to_convert), 0) AS avg_days,
                    COALESCE(SUM(po.amount_total_cents), 0) AS revenue_cents
                FROM core_conversion_logs ccl
                LEFT JOIN clients c
                    ON c.id = ccl.client_id
                LEFT JOIN payment_orders po
                    ON po.status = 'paid'
                   AND TRIM(COALESCE(po.customer_email, '')) <> ''
                   AND LOWER(TRIM(po.customer_email)) = LOWER(TRIM(COALESCE(c.email, '')))
                GROUP BY ccl.source_type
                ORDER BY total DESC
            ");
        } else {
            $stmtConversion = $pdo->prepare("
                SELECT source_type, COUNT(*) AS total, COALESCE(AVG(days_to_convert), 0) AS avg_days, 0 AS revenue_cents
                FROM core_conversion_logs
                GROUP BY source_type
                ORDER BY total DESC
            ");
        }
        $stmtConversion->execute();
        $rows = $stmtConversion->fetchAll(PDO::FETCH_ASSOC);
        $sumTotal = 0;
        $sumWeightedDays = 0.0;
        $sumRevenueCents = 0;
        foreach ($rows as $row) {
            $source = trim((string) ($row['source_type'] ?? 'manual'));
            if ($source === '') {
                $source = 'manual';
            }
            $total = (int) ($row['total'] ?? 0);
            $avgDays = round((float) ($row['avg_days'] ?? 0.0), 1);
            $revenueCents = (int) ($row['revenue_cents'] ?? 0);
            $conversion_attribution['by_source'][] = [
                'source_type' => $source,
                'total' => $total,
                'avg_days' => $avgDays,
                'revenue_cents' => $revenueCents,
            ];
            $sumTotal += $total;
            $sumWeightedDays += ((float) $avgDays * $total);
            $sumRevenueCents += $revenueCents;
        }
        $conversion_attribution['total'] = $sumTotal;
        $conversion_attribution['revenue_total_cents'] = $sumRevenueCents;
        if ($sumTotal > 0) {
            $conversion_attribution['avg_days'] = round($sumWeightedDays / $sumTotal, 1);
        }
    }

    $client_types = [];
    if (dashboard_table_exists($pdo, 'clients')) {
        $stmtClientTypes = $pdo->prepare("
            SELECT client_type, COUNT(*) AS total
            FROM clients
            GROUP BY client_type
            ORDER BY total DESC, client_type ASC
        ");
        $stmtClientTypes->execute();
        foreach ($stmtClientTypes->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $type = strtolower(trim((string) ($row['client_type'] ?? '')));
            if ($type === '') {
                $type = 'sin_tipo';
            }
            $client_types[] = [
                'type' => $type,
                'label' => match ($type) {
                    'particular' => 'Particular',
                    'empresa' => 'Empresa',
                    'autonomo' => 'Autónomo',
                    'sin_tipo' => 'Sin tipo',
                    default => ucfirst(str_replace('_', ' ', $type)),
                },
                'total' => (int) ($row['total'] ?? 0),
            ];
        }
    }

    $top_clients_interactions = [];
    if (dashboard_table_exists($pdo, 'crm_interactions') && dashboard_table_exists($pdo, 'clients')) {
        $stmtTopInteractions = $pdo->prepare("
            SELECT
                c.id AS client_id,
                c.name AS client_name,
                COUNT(ci.id) AS interactions_total,
                MAX(ci.created_at) AS last_interaction_at
            FROM clients c
            INNER JOIN crm_interactions ci ON ci.client_id = c.id
            GROUP BY c.id, c.name
            ORDER BY interactions_total DESC, last_interaction_at DESC
            LIMIT 8
        ");
        $stmtTopInteractions->execute();
        foreach ($stmtTopInteractions->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $lastTs = dashboard_parse_ts((string) ($row['last_interaction_at'] ?? ''));
            $top_clients_interactions[] = [
                'client_id' => (int) ($row['client_id'] ?? 0),
                'client_name' => (string) ($row['client_name'] ?? 'Cliente'),
                'interactions_total' => (int) ($row['interactions_total'] ?? 0),
                'last_interaction_at' => $lastTs !== null ? date('d/m/Y H:i', $lastTs) : 'Sin fecha',
            ];
        }
    }
} catch (PDOException $e) {
    error_log("Error en estadísticas dashboard: " . $e->getMessage());
    // Mantener métricas ya calculadas y solo rellenar faltantes.
    $total_users = isset($total_users) ? (int) $total_users : 0;
    $total_groups = isset($total_groups) ? (int) $total_groups : 0;
    $total_clients = isset($total_clients) ? (int) $total_clients : 0;
    $total_prospects = isset($total_prospects) ? (int) $total_prospects : 0;
    $pending_tasks = isset($pending_tasks) ? (int) $pending_tasks : 0;
    $tasks_overdue = isset($tasks_overdue) ? (int) $tasks_overdue : 0;
    $tasks_today = isset($tasks_today) ? (int) $tasks_today : 0;
    $prospects_new_7d = isset($prospects_new_7d) ? (int) $prospects_new_7d : 0;
    $conversions_month = isset($conversions_month) ? (int) $conversions_month : 0;
    $upcoming_tasks = isset($upcoming_tasks) && is_array($upcoming_tasks) ? $upcoming_tasks : [];
    $recent_tasks = isset($recent_tasks) && is_array($recent_tasks) ? $recent_tasks : [];
    $recent_leads = isset($recent_leads) && is_array($recent_leads) ? $recent_leads : [];
    $funnel_total = isset($funnel_total) && is_array($funnel_total) ? $funnel_total : ['new_leads' => 0, 'contacted' => 0, 'qualified' => 0, 'converted' => 0];
    $funnel_30d = isset($funnel_30d) && is_array($funnel_30d) ? $funnel_30d : ['new_leads' => 0, 'contacted' => 0, 'qualified' => 0, 'converted' => 0];
    $lead_evolution_12w = isset($lead_evolution_12w) && is_array($lead_evolution_12w) ? $lead_evolution_12w : [];
    $conversion_rate_total = isset($conversion_rate_total) ? (float) $conversion_rate_total : 0.0;
    $conversion_rate_30d = isset($conversion_rate_30d) ? (float) $conversion_rate_30d : 0.0;
    $user_workload = isset($user_workload) && is_array($user_workload) ? $user_workload : [];
    $lead_response_avg_hours_30d = isset($lead_response_avg_hours_30d) ? (float) $lead_response_avg_hours_30d : 0.0;
    $lead_response_samples_30d = isset($lead_response_samples_30d) ? (int) $lead_response_samples_30d : 0;
    $lead_response_daily_30d = isset($lead_response_daily_30d) && is_array($lead_response_daily_30d) ? $lead_response_daily_30d : [];
    $health_ops = isset($health_ops) && is_array($health_ops) ? $health_ops : [
        'worker_status' => 'unknown',
        'worker_errors' => 0,
        'worker_processed' => 0,
        'worker_backlog' => 0,
        'worker_last_run' => null,
        'clients_total' => 0,
        'clients_low_health' => 0,
        'health_avg' => 0.0,
    ];
    $conversion_attribution = isset($conversion_attribution) && is_array($conversion_attribution) ? $conversion_attribution : [
        'total' => 0,
        'avg_days' => 0.0,
        'revenue_total_cents' => 0,
        'by_source' => [],
    ];
    $client_types = isset($client_types) && is_array($client_types) ? $client_types : [];
    $top_clients_interactions = isset($top_clients_interactions) && is_array($top_clients_interactions) ? $top_clients_interactions : [];
}

$dashboardStats = [
    'total_users' => $total_users,
    'total_groups' => $total_groups,
    'total_clients' => $total_clients,
    'total_prospects' => $total_prospects,
    'pending_tasks' => $pending_tasks,
    'tasks_overdue' => $tasks_overdue,
    'tasks_today' => $tasks_today,
    'prospects_new_7d' => $prospects_new_7d,
    'conversions_month' => $conversions_month,
    'conversion_rate_total' => $conversion_rate_total,
    'conversion_rate_30d' => $conversion_rate_30d,
    'funnel_total' => $funnel_total,
    'funnel_30d' => $funnel_30d,
    'lead_evolution_12w' => $lead_evolution_12w,
    'user_workload' => $user_workload,
    'lead_response_avg_hours_30d' => $lead_response_avg_hours_30d,
    'lead_response_samples_30d' => $lead_response_samples_30d,
    'lead_response_daily_30d' => $lead_response_daily_30d,
    'health_ops' => $health_ops,
    'conversion_attribution' => $conversion_attribution,
    'client_types' => $client_types,
    'top_clients_interactions' => $top_clients_interactions,
    'upcoming_tasks' => $upcoming_tasks,
    'recent_tasks' => $recent_tasks,
    'recent_leads' => $recent_leads,
];

if (function_exists('app_cache')) {
    try {
        app_cache()->set($dashboardStatsCacheKey, $dashboardStats, 15);
    } catch (Throwable $e) {
        // La respuesta recién calculada sigue siendo válida sin caché.
    }
}

return $dashboardStats;
