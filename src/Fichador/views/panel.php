<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/fichador/views/panel.php - UI de fichaje + administración de horarios y ausencias
if (is_file(__DIR__ . '/../../../db.php')) {
    require_once __DIR__ . '/../../../db.php'; // core real; en preview el router ya provee $pdo
}
require_once __DIR__ . '/../actions/_schema.php';
require_once __DIR__ . '/../actions/_geo_policy.php';
require_once __DIR__ . '/../actions/_daily_close.php';
require_once __DIR__ . '/../actions/_channel_policy.php';
require_once __DIR__ . '/../actions/_monthly.php';
require_once __DIR__ . '/../actions/_report_heatmap.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

fichador_ensure_schema($pdo);
$crmClockEnabled = fichador_clock_channel_enabled($pdo, 'crm');

$userId = isset($current_user_id) ? (int) $current_user_id : (int) ($_SESSION['user_id'] ?? 0);
$groupId = isset($current_group_id) ? (int) $current_group_id : (int) ($_SESSION['group_id'] ?? 0);
$surface = match ((string) ($_GET['view'] ?? 'fichador_panel')) {
    'fichador_turnos' => 'turnos',
    'fichador_reportes' => 'reportes',
    'fichador_exportar' => 'exportar',
    default => 'fichar',
};
$latestHeatmapMonth = date('Y-m-01', strtotime('-5 months'));
$requestedHeatmapMonth = trim((string) ($_GET['heatmap_start'] ?? ''));
$heatmapStart = preg_match('/^\d{4}-(?:0[1-9]|1[0-2])$/', $requestedHeatmapMonth) === 1
    && $requestedHeatmapMonth <= substr($latestHeatmapMonth, 0, 7)
    ? $requestedHeatmapMonth : substr($latestHeatmapMonth, 0, 7);
$heatmapStartDate = new DateTimeImmutable($heatmapStart . '-01');
$heatmapPrev = $heatmapStartDate->modify('-6 months')->format('Y-m');
$heatmapNext = $heatmapStartDate->modify('+6 months')->format('Y-m');
$heatmapCanNext = $heatmapNext <= substr($latestHeatmapMonth, 0, 7);
$heatmap = ['start' => $heatmapStartDate->format('Y-m-d'), 'end' => $heatmapStartDate->modify('+6 months -1 day')->format('Y-m-d'), 'days' => [], 'worked' => 0, 'absent' => 0, 'mixed' => 0];
$heatmapAssetUrl = static fn (string $path): string => function_exists('app_path') ? app_path($path) : '/' . $path;
$canManage = isset($gestor_modulos) && method_exists($gestor_modulos, 'tienePermiso')
    ? $gestor_modulos->tienePermiso('fichador', 'fichador_admin.gestionar', $groupId)
    : false;
// Preview standalone (sin core): no existe $gestor_modulos; se opera como gestor.
if (!isset($gestor_modulos) && !is_file(__DIR__ . '/../../../auth.php')) {
    $canManage = true;
}
$canClock = isset($gestor_modulos) && method_exists($gestor_modulos, 'tienePermiso')
    ? $gestor_modulos->tienePermiso('fichador', 'fichador_panel.fichar', $groupId)
    : $canManage;
$canRequestAbsence = isset($gestor_modulos) && method_exists($gestor_modulos, 'tienePermiso')
    ? $gestor_modulos->tienePermiso('fichador', 'fichador_reportes.solicitar', $groupId)
    : $canManage;

$actionOk = null;
$actionError = null;
if (isset($module_action_result) && is_array($module_action_result)) {
    $actionOk = $module_action_result['ok'] ?? false;
    $actionError = $module_action_result['error'] ?? null;
}

$currentState = 'out';
$canStartNewShift = false;
$history = [];
$myAbsences = [];
$myMonthlyStatements = [];
$myShifts = [];
$myHours = ['today' => 0, 'week' => 0, 'month' => 0];
$pendingAbsences = [];
$dailyKpis = [
    'staff_active' => 0,
    'clocked_in' => 0,
    'planned_today' => 0,
    'missing_clock_out' => 0,
];
$todayShiftRows = [];
$todayComparativeRows = [];
$settings = [
    'geolocation_required' => 0,
    'workday_start' => '09:00',
    'workday_end' => '18:00',
    'tolerance_minutes' => 10,
    'max_accuracy_meters' => 150,
    'geofence_enabled' => 0,
    'geofence_radius_meters' => 150,
];
$geoPolicy = fichador_geo_policy_from_settings_row($settings);

if ($userId > 0) {
    try {
        $monthlyStmt = $pdo->prepare('SELECT work_month, observed_minutes, ordinary_minutes, complementary_minutes, source_hash, acknowledged_at FROM time_clock_monthly_statement WHERE user_id = :user_id ORDER BY work_month DESC LIMIT 12');
        $monthlyStmt->execute([':user_id' => $userId]);
        $myMonthlyStatements = $monthlyStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($myMonthlyStatements as &$monthlyRow) {
            $basis = fichador_month_basis($pdo, $userId, (string) $monthlyRow['work_month']);
            $monthlyRow['is_current'] = $basis['source_hash'] === (string) $monthlyRow['source_hash'] && $basis['incomplete'] === 0;
        }
        unset($monthlyRow);
        $settingsStmt = $pdo->query('
            SELECT geolocation_required, workday_start, workday_end, tolerance_minutes, max_accuracy_meters, geofence_enabled, geofence_radius_meters
            FROM time_clock_settings
            ORDER BY id ASC
            LIMIT 1
        ');
        $settingsRow = $settingsStmt ? $settingsStmt->fetch(PDO::FETCH_ASSOC) : null;
        if (is_array($settingsRow)) {
            $settings['geolocation_required'] = (int) ($settingsRow['geolocation_required'] ?? 0);
            $settings['workday_start'] = (string) ($settingsRow['workday_start'] ?? '09:00');
            $settings['workday_end'] = (string) ($settingsRow['workday_end'] ?? '18:00');
            $settings['tolerance_minutes'] = (int) ($settingsRow['tolerance_minutes'] ?? 10);
            $settings['max_accuracy_meters'] = (int) ($settingsRow['max_accuracy_meters'] ?? 150);
            $settings['geofence_enabled'] = (int) ($settingsRow['geofence_enabled'] ?? 0);
            $settings['geofence_radius_meters'] = (int) ($settingsRow['geofence_radius_meters'] ?? 150);
        }
        $geoPolicy = fichador_geo_policy_from_settings_row($settings);

        $lastStmt = $pdo->prepare('
            SELECT clock_type, clocked_at
            FROM time_clock_entries
            WHERE user_id = :user_id
            ORDER BY clocked_at DESC, id DESC
            LIMIT 1
        ');
        $lastStmt->execute([':user_id' => $userId]);
        $lastEntry = $lastStmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $lastType = (string) ($lastEntry['clock_type'] ?? 'out');
        $canStartNewShift = $lastType !== 'out' && substr((string) ($lastEntry['clocked_at'] ?? ''), 0, 10) < date('Y-m-d');
        if (in_array($lastType, ['in', 'out', 'break_start', 'break_end'], true)) {
            $currentState = $lastType;
        } else {
            $currentState = 'out';
        }

        $historyStmt = $pdo->prepare('
            SELECT clock_type, clocked_at, timezone, latitude, longitude, accuracy_meters
            FROM time_clock_entries
            WHERE user_id = :user_id
            ORDER BY clocked_at DESC, id DESC
            LIMIT 20
        ');
        $historyStmt->execute([':user_id' => $userId]);
        $history = $historyStmt->fetchAll(PDO::FETCH_ASSOC);

        $myAbsStmt = $pdo->prepare('
            SELECT id, absence_type, start_date, start_time, end_date, end_time, status, notes, review_notes, created_at
            FROM time_clock_absences
            WHERE user_id = :user_id
            ORDER BY created_at DESC, id DESC
            LIMIT 20
        ');
        $myAbsStmt->execute([':user_id' => $userId]);
        $myAbsences = $myAbsStmt->fetchAll(PDO::FETCH_ASSOC);

        // Mis horas: minutos trabajados hoy / semana / mes a partir de los fichajes
        // (pares in/break_end → break_start/out; el tramo abierto cuenta hasta ahora).
        $monthStart = date('Y-m-01');
        $weekStart = date('Y-m-d', strtotime('monday this week'));
        $todayYmd = date('Y-m-d');
        $myEntriesStmt = $pdo->prepare('
            SELECT clock_type, clocked_at
            FROM time_clock_entries
            WHERE user_id = :user_id AND DATE(clocked_at) >= :from_date
            ORDER BY clocked_at ASC, id ASC
        ');
        $entryScanFrom = date('Y-m-d', strtotime(min($monthStart, $weekStart) . ' -1 day'));
        $myEntriesStmt->execute([':user_id' => $userId, ':from_date' => $entryScanFrom]);
        $myHours = ['today' => 0, 'week' => 0, 'month' => 0];
        $openTs = null;
        $addWorked = static function (int $from, int $to) use (&$myHours, $todayYmd, $weekStart, $monthStart): void {
            if ($to <= $from) {
                return;
            }
            foreach (['today' => $todayYmd, 'week' => $weekStart, 'month' => $monthStart] as $bucket => $boundaryDate) {
                $boundary = strtotime($boundaryDate . ' 00:00:00');
                if ($boundary !== false && $to > $boundary) {
                    $myHours[$bucket] += (int) floor(($to - max($from, (int) $boundary)) / 60);
                }
            }
        };
        foreach (($myEntriesStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $mev) {
            $mtype = strtolower(trim((string) ($mev['clock_type'] ?? '')));
            $mts = strtotime((string) ($mev['clocked_at'] ?? ''));
            if ($mts === false) {
                continue;
            }
            if ($mtype === 'in' || $mtype === 'break_end') {
                $openTs = (int) $mts;
            } elseif (($mtype === 'out' || $mtype === 'break_start') && $openTs !== null) {
                $addWorked($openTs, (int) $mts);
                $openTs = null;
            }
        }
        if ($openTs !== null) {
            $addWorked($openTs, time());
        }

        // Mis turnos: planificación propia de los próximos 14 días.
        $myShiftsStmt = $pdo->prepare('
            SELECT sh.work_date, sh.planned_start, sh.planned_end, sh.status, sh.notes, sc.name AS schedule_name
            FROM time_clock_shifts sh
            LEFT JOIN time_clock_schedules sc ON sc.id = sh.schedule_id
            WHERE sh.user_id = :user_id AND sh.work_date >= :from_date AND sh.work_date <= :to_date
            ORDER BY sh.work_date ASC
            LIMIT 30
        ');
        $myShiftsStmt->execute([
            ':user_id' => $userId,
            ':from_date' => $todayYmd,
            ':to_date' => date('Y-m-d', strtotime('+14 days')),
        ]);
        $myShifts = $myShiftsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        if ($canManage) {
            $pendingStmt = $pdo->prepare('
                SELECT a.id, a.user_id, a.absence_type, a.start_date, a.end_date, a.status, a.notes, a.created_at,
                       u.name AS user_name, u.email AS user_email
                FROM time_clock_absences a
                LEFT JOIN users u ON u.id = a.user_id
                WHERE a.status = :status
                ORDER BY a.created_at ASC, a.id ASC
                LIMIT 100
            ');
            $pendingStmt->execute([':status' => 'pending']);
            $pendingAbsences = $pendingStmt->fetchAll(PDO::FETCH_ASSOC);

            $staffCountStmt = $pdo->query("SELECT COUNT(*) FROM time_clock_staff WHERE employment_status = 'active'");
            $dailyKpis['staff_active'] = (int) ($staffCountStmt ? $staffCountStmt->fetchColumn() : 0);

            $clockedInStmt = $pdo->query("
                SELECT COUNT(*)
                FROM (
                    SELECT tce.user_id, MAX(tce.id) AS max_id
                    FROM time_clock_entries tce
                    GROUP BY tce.user_id
                ) x
                INNER JOIN time_clock_entries last_e ON last_e.id = x.max_id
                WHERE last_e.clock_type IN ('in', 'break_end')
            ");
            $dailyKpis['clocked_in'] = (int) ($clockedInStmt ? $clockedInStmt->fetchColumn() : 0);

            $todayDate = date('Y-m-d');
            $plannedStmt = $pdo->prepare('SELECT COUNT(*) FROM time_clock_shifts WHERE work_date = :work_date');
            $plannedStmt->execute([':work_date' => $todayDate]);
            $dailyKpis['planned_today'] = (int) $plannedStmt->fetchColumn();

            // Jornadas de días ANTERIORES cuyo último evento no fue 'out' (olvidos de salida).
            $missingStmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM (
                    SELECT tce.user_id, MAX(tce.id) AS max_id
                    FROM time_clock_entries tce
                    WHERE DATE(tce.clocked_at) < :today
                    GROUP BY tce.user_id, DATE(tce.clocked_at)
                ) x
                INNER JOIN time_clock_entries last_e ON last_e.id = x.max_id
                WHERE last_e.clock_type IN ('in', 'break_start', 'break_end')
            ");
            $missingStmt->execute([':today' => $todayDate]);
            $dailyKpis['missing_clock_out'] = (int) $missingStmt->fetchColumn();

            $todayShiftStmt = $pdo->prepare('
                SELECT sh.user_id, sh.work_date, sh.planned_start, sh.planned_end, sh.status, u.name AS user_name, sc.name AS schedule_name
                FROM time_clock_shifts sh
                LEFT JOIN users u ON u.id = sh.user_id
                LEFT JOIN time_clock_schedules sc ON sc.id = sh.schedule_id
                WHERE sh.work_date = :work_date
                ORDER BY COALESCE(sh.planned_start, "99:99"), COALESCE(u.name, "")
                LIMIT 50
            ');
            $todayShiftStmt->execute([':work_date' => $todayDate]);
            $todayShiftRows = $todayShiftStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

            $cmpStmt = $pdo->prepare('
                SELECT
                    s.user_id,
                    u.name AS user_name,
                    s.schedule_id,
                    s.weekly_hours,
                    sh.work_date,
                    sh.planned_start,
                    sh.planned_end,
                    sh.status AS shift_status,
                    sc.start_time AS schedule_start,
                    sc.end_time AS schedule_end,
                    sc.split_start_time,
                    sc.split_end_time,
                    sc.break_minutes,
                    sc.tolerance_minutes AS schedule_tolerance
                FROM time_clock_staff s
                LEFT JOIN users u ON u.id = s.user_id
                LEFT JOIN time_clock_shifts sh ON sh.user_id = s.user_id AND sh.work_date = :work_date
                LEFT JOIN time_clock_schedules sc ON sc.id = COALESCE(sh.schedule_id, s.schedule_id)
                WHERE s.employment_status = :employment_status
                ORDER BY COALESCE(u.name, "")
                LIMIT 200
            ');
            $cmpStmt->execute([
                ':work_date' => $todayDate,
                ':employment_status' => 'active',
            ]);
            $staffToday = $cmpStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

            $entriesStmt = $pdo->prepare('
                SELECT user_id, clock_type, clocked_at
                FROM time_clock_entries
                WHERE DATE(clocked_at) = :work_date
                ORDER BY user_id ASC, clocked_at ASC, id ASC
            ');
            $entriesStmt->execute([':work_date' => $todayDate]);
            $entriesRows = $entriesStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $entriesByUser = [];
            foreach ($entriesRows as $erow) {
                $uid = (int) ($erow['user_id'] ?? 0);
                if ($uid <= 0) {
                    continue;
                }
                if (!isset($entriesByUser[$uid])) {
                    $entriesByUser[$uid] = [];
                }
                $entriesByUser[$uid][] = $erow;
            }

            $minutesToHm = static function (int $minutes): string {
                $m = max(0, $minutes);
                $h = intdiv($m, 60);
                $r = $m % 60;
                return str_pad((string) $h, 2, '0', STR_PAD_LEFT) . ':' . str_pad((string) $r, 2, '0', STR_PAD_LEFT);
            };
            foreach ($staffToday as $srow) {
                $uid = (int) ($srow['user_id'] ?? 0);
                if ($uid <= 0) {
                    continue;
                }
                $tol = (int) ($srow['schedule_tolerance'] ?? $settings['tolerance_minutes'] ?? 10);
                if ($tol < 0) {
                    $tol = 0;
                }
                if ($tol > 240) {
                    $tol = 240;
                }

                $plannedIntervals = fichador_planned_intervals(
                    $todayDate,
                    $srow,
                    (string) ($settings['workday_start'] ?? '09:00'),
                    (string) ($settings['workday_end'] ?? '18:00')
                );
                $plannedStartTs = $plannedIntervals[0][0] ?? null;
                $plannedMin = 0;
                foreach ($plannedIntervals as [$plannedFrom, $plannedUntil]) {
                    $plannedMin += max(0, (int) floor(($plannedUntil - $plannedFrom) / 60));
                }
                if (count($plannedIntervals) <= 1) {
                    $plannedMin = max(0, $plannedMin - max(0, (int) ($srow['break_minutes'] ?? 0)));
                }

                $events = $entriesByUser[$uid] ?? [];
                $firstInTs = null;
                $workedMin = 0;
                $workedSegments = [];
                $openInTs = null;
                foreach ($events as $ev) {
                    $evType = strtolower(trim((string) ($ev['clock_type'] ?? '')));
                    $evTs = strtotime((string) ($ev['clocked_at'] ?? ''));
                    if ($evTs === false) {
                        continue;
                    }
                    $evTs = (int) $evTs;
                    if ($evType === 'in' || $evType === 'break_end') {
                        if ($firstInTs === null) {
                            $firstInTs = $evTs;
                        }
                        $openInTs = $evTs;
                        continue;
                    }
                    if ($evType === 'out' || $evType === 'break_start') {
                        if ($openInTs !== null && $evTs > $openInTs) {
                            $workedMin += (int) floor(($evTs - $openInTs) / 60);
                            $workedSegments[] = [$openInTs, $evTs];
                        }
                        $openInTs = null;
                        continue;
                    }
                }
                if ($openInTs !== null) {
                    $nowTs = time();
                    if ($nowTs > $openInTs) {
                        $workedMin += (int) floor(($nowTs - $openInTs) / 60);
                        $workedSegments[] = [$openInTs, $nowTs];
                    }
                }

                $lateMin = 0;
                if ($plannedStartTs !== null && $firstInTs !== null) {
                    $lateMin = max(0, (int) floor(($firstInTs - $plannedStartTs) / 60) - $tol);
                }
                $extraMin = max(0, $workedMin - $plannedMin);

                $nightMin = fichador_night_minutes($workedSegments);

                $todayComparativeRows[] = [
                    'user_name' => (string) ($srow['user_name'] ?? ('Usuario #' . $uid)),
                    'planned' => $plannedMin > 0 ? $minutesToHm($plannedMin) : '--:--',
                    'worked' => $workedMin > 0 ? $minutesToHm($workedMin) : '00:00',
                    'late' => $lateMin,
                    'extra' => $extraMin,
                    'night' => $nightMin,
                    'shift_status' => (string) ($srow['shift_status'] ?? 'planned'),
                ];
            }
        }
    } catch (PDOException $e) {
        $actionError = 'No se pudo cargar la información del fichador.';
        error_log('Error en fichador panel: ' . $e->getMessage());
    }
}

if ($surface === 'reportes' && $userId > 0) {
    try {
        $heatmap = fichador_report_heatmap($pdo, $userId, $heatmapStart);
    } catch (PDOException $e) {
        $actionError = 'No se pudo cargar el resumen de jornadas y ausencias.';
        error_log('Error en fichador heatmap: ' . $e->getMessage());
    }
}

$statusClass = function (string $status): string {
    return match ($status) {
        'approved' => 'bg-emerald-500/10 text-emerald-700',
        'rejected' => 'bg-red-500/10 text-red-700',
        default => 'bg-amber-500/10 text-amber-700',
    };
};
?>
<?php
    $moduleHeroActionsHtml = '';
    $moduleHeroKey = 'fichador';
    $moduleHeroTitle = match ($surface) {
        'turnos' => 'Mis turnos',
        'reportes' => 'Reportes',
        'exportar' => 'Exportar',
        default => 'Fichar',
    };
    $moduleHeroDescription = 'Fichador';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>

<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6">
    <?php if ($actionOk === true): ?>
        <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-emerald-700">Operación de fichador ejecutada correctamente.</p>
        </div>
    <?php elseif ($actionError): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-red-700"><?php echo s((string) $actionError); ?></p>
        </div>
    <?php endif; ?>

    <?php if ($surface === 'fichar'): ?>
    <div class="flex flex-col md:flex-row md:items-end justify-between gap-6">
        <div class="px-4 py-2 rounded-md border border-secondary/20 bg-surface">
            <p class="label-mono text-[10px] <?php echo in_array($currentState, ['in', 'break_end'], true) ? 'text-emerald-700' : ($currentState === 'break_start' ? 'text-amber-700' : 'text-secondary'); ?>">
                Estado actual: <?php
                    echo $currentState === 'in' ? 'Dentro (trabajando)'
                        : ($currentState === 'break_start' ? 'En pausa'
                        : ($currentState === 'break_end' ? 'Dentro (retomado)' : 'Fuera'));
                ?>
            </p>
        </div>
    </div>

    <div class="space-y-6">
    <?php if ($crmClockEnabled && $canClock): ?>
    <div class="bg-surface rounded-lg border border-secondary/10 shadow-xs p-6">
        <div id="fichador-geo-error" class="hidden mb-4 bg-red-500/10 border border-red-500/30 rounded-md px-3 py-2">
            <p class="label-mono text-[10px] text-red-700"></p>
        </div>
        <div id="fichador-geo-status" class="hidden mb-4 bg-neutral/40 border border-secondary/20 rounded-md px-3 py-2">
            <p class="label-mono text-[10px] text-secondary"></p>
        </div>
        <div class="flex flex-wrap justify-center gap-3">
            <form hx-post="router.php?view=fichador_panel&action=clock" hx-target="#main-content" hx-swap="innerHTML" class="clock-form" data-clock-form="in" data-geo-required="<?php echo $geoPolicy['geo_capture_required'] ? '1' : '0'; ?>" data-geo-optional="<?php echo $geoPolicy['geo_capture_required'] ? '0' : '1'; ?>" data-geo-reason="<?php echo $geoPolicy['geofence_enabled'] ? 'geofence' : ($geoPolicy['geolocation_required'] ? 'required' : 'optional'); ?>" data-max-accuracy="<?php echo (int) $settings['max_accuracy_meters']; ?>">
                <input type="hidden" name="clock_type" value="in">
                <input type="hidden" name="new_shift" value="<?php echo $canStartNewShift ? '1' : '0'; ?>">
                <input type="hidden" name="latitude" value="">
                <input type="hidden" name="longitude" value="">
                <input type="hidden" name="accuracy_meters" value="">
                <input type="hidden" name="timezone" value="">
                <button type="submit" <?php echo $currentState !== 'out' && !$canStartNewShift ? 'disabled' : ''; ?> class="px-6 py-4 rounded-md font-display font-bold uppercase tracking-tight text-sm transition-all <?php echo $currentState !== 'out' && !$canStartNewShift ? 'bg-neutral text-secondary border border-secondary/20 cursor-not-allowed' : 'bg-emerald-600 text-white hover:brightness-110'; ?>"><?php echo $canStartNewShift ? 'Nueva jornada · anterior incompleta' : 'Fichar entrada'; ?></button>
            </form>
            <form hx-post="router.php?view=fichador_panel&action=clock" hx-target="#main-content" hx-swap="innerHTML" class="clock-form" data-clock-form="out" data-geo-required="<?php echo $geoPolicy['geo_capture_required'] ? '1' : '0'; ?>" data-geo-optional="<?php echo $geoPolicy['geo_capture_required'] ? '0' : '1'; ?>" data-geo-reason="<?php echo $geoPolicy['geofence_enabled'] ? 'geofence' : ($geoPolicy['geolocation_required'] ? 'required' : 'optional'); ?>" data-max-accuracy="<?php echo (int) $settings['max_accuracy_meters']; ?>">
                <input type="hidden" name="clock_type" value="out">
                <input type="hidden" name="latitude" value="">
                <input type="hidden" name="longitude" value="">
                <input type="hidden" name="accuracy_meters" value="">
                <input type="hidden" name="timezone" value="">
                <button type="submit" <?php echo $currentState === 'out' ? 'disabled' : ''; ?> class="px-6 py-4 rounded-md font-display font-bold uppercase tracking-tight text-sm transition-all <?php echo $currentState === 'out' ? 'bg-neutral text-secondary border border-secondary/20 cursor-not-allowed' : 'bg-tertiary text-white hover:brightness-110'; ?>">Fichar salida</button>
            </form>
            <form hx-post="router.php?view=fichador_panel&action=clock" hx-target="#main-content" hx-swap="innerHTML" class="clock-form" data-clock-form="break_start" data-geo-required="<?php echo $geoPolicy['geo_capture_required'] ? '1' : '0'; ?>" data-geo-optional="<?php echo $geoPolicy['geo_capture_required'] ? '0' : '1'; ?>" data-geo-reason="<?php echo $geoPolicy['geofence_enabled'] ? 'geofence' : ($geoPolicy['geolocation_required'] ? 'required' : 'optional'); ?>" data-max-accuracy="<?php echo (int) $settings['max_accuracy_meters']; ?>">
                <input type="hidden" name="clock_type" value="break_start">
                <input type="hidden" name="latitude" value="">
                <input type="hidden" name="longitude" value="">
                <input type="hidden" name="accuracy_meters" value="">
                <input type="hidden" name="timezone" value="">
                <button type="submit" <?php echo !in_array($currentState, ['in', 'break_end'], true) ? 'disabled' : ''; ?> class="px-6 py-4 rounded-md font-display font-bold uppercase tracking-tight text-sm transition-all <?php echo !in_array($currentState, ['in', 'break_end'], true) ? 'bg-neutral text-secondary border border-secondary/20 cursor-not-allowed' : 'bg-amber-500 text-white hover:brightness-110'; ?>">Iniciar pausa</button>
            </form>
            <form hx-post="router.php?view=fichador_panel&action=clock" hx-target="#main-content" hx-swap="innerHTML" class="clock-form" data-clock-form="break_end" data-geo-required="<?php echo $geoPolicy['geo_capture_required'] ? '1' : '0'; ?>" data-geo-optional="<?php echo $geoPolicy['geo_capture_required'] ? '0' : '1'; ?>" data-geo-reason="<?php echo $geoPolicy['geofence_enabled'] ? 'geofence' : ($geoPolicy['geolocation_required'] ? 'required' : 'optional'); ?>" data-max-accuracy="<?php echo (int) $settings['max_accuracy_meters']; ?>">
                <input type="hidden" name="clock_type" value="break_end">
                <input type="hidden" name="latitude" value="">
                <input type="hidden" name="longitude" value="">
                <input type="hidden" name="accuracy_meters" value="">
                <input type="hidden" name="timezone" value="">
                <button type="submit" <?php echo $currentState !== 'break_start' ? 'disabled' : ''; ?> class="px-6 py-4 rounded-md font-display font-bold uppercase tracking-tight text-sm transition-all <?php echo $currentState !== 'break_start' ? 'bg-neutral text-secondary border border-secondary/20 cursor-not-allowed' : 'bg-blue-600 text-white hover:brightness-110'; ?>">Finalizar pausa</button>
            </form>
        </div>
    </div>
    <?php else: ?>
    <p class="bg-surface rounded-lg border border-secondary/10 p-4 text-sm text-secondary"><?php echo $crmClockEnabled ? 'No tienes permiso para fichar desde CRM.' : 'El fichaje desde CRM está desactivado. Tus registros y descargas siguen disponibles.'; ?></p>
    <?php endif; ?>

    <?php $fmtHm = static fn (int $m): string => sprintf('%02d:%02d', intdiv(max(0, $m), 60), max(0, $m) % 60); ?>
    <div class="flex flex-wrap justify-center gap-5">
        <article class="w-full sm:w-64 bg-surface rounded-lg border border-secondary/10 p-4"><p class="label-mono text-[10px] text-secondary mb-1">Mis horas hoy</p><p class="text-2xl font-display font-bold text-primary"><?php echo s($fmtHm((int) $myHours['today'])); ?></p></article>
        <article class="w-full sm:w-64 bg-surface rounded-lg border border-secondary/10 p-4"><p class="label-mono text-[10px] text-secondary mb-1">Mis horas esta semana</p><p class="text-2xl font-display font-bold text-primary"><?php echo s($fmtHm((int) $myHours['week'])); ?></p></article>
        <article class="w-full sm:w-64 bg-surface rounded-lg border border-secondary/10 p-4"><p class="label-mono text-[10px] text-secondary mb-1">Mis horas este mes</p><p class="text-2xl font-display font-bold text-primary"><?php echo s($fmtHm((int) $myHours['month'])); ?></p></article>
    </div>
    </div>
    <?php endif; ?>

    <?php if ($surface === 'exportar'): ?>
    <div class="bg-surface rounded-lg border border-secondary/10 shadow-xs p-6 w-full max-w-lg space-y-4">
            <p class="label-mono text-secondary">Descargar mis datos en CSV</p>
            <div class="flex flex-col gap-3">
                <form method="post" action="router.php?view=fichador_exportar&action=export_report_section" target="_blank">
                    <input type="hidden" name="dataset" value="entries">
                    <button type="submit" class="w-full px-3 py-2 rounded-xs label-mono text-[9px] border border-secondary/20 text-secondary hover:text-primary hover:border-primary/20">Mis fichajes (CSV)</button>
                </form>
                <form method="post" action="router.php?view=fichador_exportar&action=export_report_section" target="_blank">
                    <input type="hidden" name="dataset" value="summary">
                    <button type="submit" class="w-full px-3 py-2 rounded-xs label-mono text-[9px] border border-secondary/20 text-secondary hover:text-primary hover:border-primary/20">Mis horas por día (CSV)</button>
                </form>
                <form method="post" action="router.php?view=fichador_exportar&action=export_report_section" target="_blank">
                    <input type="hidden" name="dataset" value="shifts">
                    <button type="submit" class="w-full px-3 py-2 rounded-xs label-mono text-[9px] border border-secondary/20 text-secondary hover:text-primary hover:border-primary/20">Mis turnos (CSV)</button>
                </form>
                <form method="post" action="router.php?view=fichador_exportar&action=export_report_section" target="_blank">
                    <input type="hidden" name="dataset" value="absences">
                    <button type="submit" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> w-full">Mis ausencias y permisos (CSV)</button>
                </form>
                <form method="post" action="router.php?view=fichador_exportar&action=export_report_section" target="_blank">
                    <input type="hidden" name="dataset" value="monthly">
                    <button type="submit" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> w-full">Mis resúmenes mensuales (CSV)</button>
                </form>
            </div>
    </div>
    <?php endif; ?>

    <?php if ($surface === 'turnos'): ?>
    <div class="space-y-6">
        <div class="bg-surface rounded-lg border border-secondary/10 shadow-xs overflow-hidden">
            <div class="px-6 py-4 border-b border-secondary/10 bg-neutral/20">
                <p class="label-mono text-[10px] text-secondary">Mis próximos turnos (14 días)</p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse min-w-[640px]">
                    <thead><tr class="bg-neutral/40 border-b border-secondary/10"><th class="px-6 py-3 label-mono text-secondary">Fecha</th><th class="px-6 py-3 label-mono text-secondary">Horario</th><th class="px-6 py-3 label-mono text-secondary">Tramo</th><th class="px-6 py-3 label-mono text-secondary">Estado</th><th class="px-6 py-3 label-mono text-secondary">Nota</th></tr></thead>
                    <tbody class="divide-y divide-secondary/10">
                        <?php if (empty($myShifts)): ?>
                            <tr><td colspan="5" class="px-6 py-8 text-center label-mono text-[10px] text-secondary">No tienes turnos planificados en los próximos 14 días.</td></tr>
                        <?php else: foreach ($myShifts as $ms): ?>
                            <tr>
                                <td class="px-6 py-3 label-mono text-[10px] text-primary"><?php echo s((string) date('d/m/Y', strtotime((string) ($ms['work_date'] ?? 'now')))); ?></td>
                                <td class="px-6 py-3 label-mono text-[10px] text-secondary"><?php echo s((string) (($ms['schedule_name'] ?? '') !== '' ? $ms['schedule_name'] : 'Manual')); ?></td>
                                <td class="px-6 py-3 label-mono text-[10px] text-secondary"><?php echo s((string) (($ms['planned_start'] ?? '') !== '' ? $ms['planned_start'] : '--:--')); ?> - <?php echo s((string) (($ms['planned_end'] ?? '') !== '' ? $ms['planned_end'] : '--:--')); ?></td>
                                <td class="px-6 py-3"><span class="inline-flex px-2 py-1 rounded-xs label-mono text-[9px] <?php echo (string) ($ms['status'] ?? 'planned') === 'planned' ? 'bg-blue-500/10 text-blue-700' : 'bg-neutral/40 text-secondary'; ?>"><?php echo s((string) ($ms['status'] ?? 'planned')); ?></span></td>
                                <td class="px-6 py-3 text-sm text-secondary"><?php echo s((string) ($ms['notes'] ?? '')); ?></td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <?php if ($canManage): ?>
        <div class="space-y-6">
        <div class="bg-surface rounded-lg border border-secondary/10 shadow-xs overflow-hidden">
            <div class="px-6 py-4 border-b border-secondary/10 bg-neutral/20">
                <p class="label-mono text-[10px] text-secondary">Turnos de hoy</p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse min-w-[760px]">
                    <thead><tr class="bg-neutral/40 border-b border-secondary/10"><th class="px-6 py-4 label-mono text-secondary">Empleado</th><th class="px-6 py-4 label-mono text-secondary">Horario</th><th class="px-6 py-4 label-mono text-secondary">Tramo</th><th class="px-6 py-4 label-mono text-secondary">Estado</th></tr></thead>
                    <tbody class="divide-y divide-secondary/10">
                        <?php if (empty($todayShiftRows)): ?>
                            <tr><td colspan="4" class="px-6 py-8 text-center label-mono text-[10px] text-secondary">No hay turnos planificados para hoy.</td></tr>
                        <?php else: foreach ($todayShiftRows as $tr): ?>
                            <tr>
                                <td class="px-6 py-3 text-sm text-primary"><?php echo s((string) ($tr['user_name'] ?? 'Usuario')); ?></td>
                                <td class="px-6 py-3 label-mono text-[10px] text-secondary"><?php echo s((string) ($tr['schedule_name'] ?? 'Manual')); ?></td>
                                <td class="px-6 py-3 label-mono text-[10px] text-secondary"><?php echo s((string) ($tr['planned_start'] ?? '--:--')); ?> - <?php echo s((string) ($tr['planned_end'] ?? '--:--')); ?></td>
                                <td class="px-6 py-3"><span class="inline-flex px-2 py-1 rounded-xs label-mono text-[9px] <?php echo (string) ($tr['status'] ?? 'planned') === 'planned' ? 'bg-blue-500/10 text-blue-700' : 'bg-neutral/40 text-secondary'; ?>"><?php echo s((string) ($tr['status'] ?? 'planned')); ?></span></td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="bg-surface rounded-lg border border-secondary/10 shadow-xs overflow-hidden">
            <div class="px-6 py-4 border-b border-secondary/10 bg-neutral/20">
                <p class="label-mono text-[10px] text-secondary">Comparativa hoy (planificado vs real)</p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse min-w-[900px]">
                    <thead>
                        <tr class="bg-neutral/40 border-b border-secondary/10">
                            <th class="px-6 py-4 label-mono text-secondary">Empleado</th>
                            <th class="px-6 py-4 label-mono text-secondary">Planificado</th>
                            <th class="px-6 py-4 label-mono text-secondary">Trabajado</th>
                            <th class="px-6 py-4 label-mono text-secondary">Retraso</th>
                            <th class="px-6 py-4 label-mono text-secondary">Extra</th>
                            <th class="px-6 py-4 label-mono text-secondary">Nocturnas</th>
                            <th class="px-6 py-4 label-mono text-secondary">Estado turno</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-secondary/10">
                        <?php if (empty($todayComparativeRows)): ?>
                            <tr><td colspan="7" class="px-6 py-8 text-center label-mono text-[10px] text-secondary">Sin datos de comparativa para hoy.</td></tr>
                        <?php else: ?>
                            <?php foreach ($todayComparativeRows as $cr): ?>
                                <tr>
                                    <td class="px-6 py-3 text-sm text-primary"><?php echo s((string) ($cr['user_name'] ?? 'Usuario')); ?></td>
                                    <td class="px-6 py-3 label-mono text-[10px] text-secondary"><?php echo s((string) ($cr['planned'] ?? '--:--')); ?></td>
                                    <td class="px-6 py-3 label-mono text-[10px] text-primary"><?php echo s((string) ($cr['worked'] ?? '00:00')); ?></td>
                                    <td class="px-6 py-3 label-mono text-[10px] <?php echo ((int) ($cr['late'] ?? 0)) > 0 ? 'text-amber-700' : 'text-secondary'; ?>"><?php echo (int) ($cr['late'] ?? 0); ?> min</td>
                                    <td class="px-6 py-3 label-mono text-[10px] <?php echo ((int) ($cr['extra'] ?? 0)) > 0 ? 'text-emerald-700' : 'text-secondary'; ?>"><?php echo (int) ($cr['extra'] ?? 0); ?> min</td>
                                    <td class="px-6 py-3 label-mono text-[10px] <?php echo ((int) ($cr['night'] ?? 0)) > 0 ? 'text-blue-700' : 'text-secondary'; ?>"><?php echo (int) ($cr['night'] ?? 0); ?> min</td>
                                    <td class="px-6 py-3"><span class="inline-flex px-2 py-1 rounded-xs label-mono text-[9px] <?php echo (string) ($cr['shift_status'] ?? 'planned') === 'planned' ? 'bg-blue-500/10 text-blue-700' : 'bg-neutral/40 text-secondary'; ?>"><?php echo s((string) ($cr['shift_status'] ?? 'planned')); ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        </div>
    <?php endif; ?>
    <?php endif; ?>

    <?php if ($surface === 'fichar'): ?>
    <?php
        // Agrupa los fichajes por día para mostrar la secuencia completa (entrada-salida
        // o entrada-pausa-reinicio-salida) en una sola línea, con la fecha una única vez.
        $historyByDay = [];
        foreach ($history as $row) {
            $hts = strtotime((string) ($row['clocked_at'] ?? 'now'));
            $hday = date('Y-m-d', $hts !== false ? $hts : time());
            $historyByDay[$hday][] = $row;
        }
        foreach ($historyByDay as $hday => $hrows) {
            $historyByDay[$hday] = array_reverse($hrows);
        }
        $clockTypeLabel = static fn (string $t): string => $t === 'in' ? 'Entrada' : ($t === 'out' ? 'Salida' : ($t === 'break_start' ? 'Pausa' : 'Reinicio'));
        $clockTypeClass = static fn (string $t): string => $t === 'in' ? 'bg-emerald-500/10 text-emerald-700' : ($t === 'out' ? 'bg-tertiary/10 text-tertiary' : ($t === 'break_start' ? 'bg-amber-500/10 text-amber-700' : 'bg-blue-500/10 text-blue-700'));
    ?>
    <div class="bg-surface rounded-lg border border-secondary/10 shadow-xs overflow-hidden">
        <div class="px-6 py-4 border-b border-secondary/10 bg-neutral/20">
            <p class="label-mono text-[10px] text-secondary">Últimos fichajes</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse min-w-[780px]">
                <thead>
                    <tr class="bg-neutral/40 border-b border-secondary/10">
                        <th class="px-6 py-4 label-mono text-secondary">Fecha</th>
                        <th class="px-6 py-4 label-mono text-secondary">Registro</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-secondary/10">
                    <?php if (empty($historyByDay)): ?>
                        <tr><td colspan="2" class="px-6 py-10 text-center label-mono text-[10px] text-secondary">Sin fichajes aún.</td></tr>
                    <?php else: ?>
                        <?php foreach ($historyByDay as $hday => $hrows): ?>
                            <tr>
                                <td class="px-6 py-4 label-mono text-[10px] text-primary whitespace-nowrap align-top"><?php echo s((string) date('d/m/Y', strtotime($hday))); ?></td>
                                <td class="px-6 py-4">
                                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                        <?php foreach ($hrows as $hi => $hrow): ?>
                                            <?php $htype = (string) ($hrow['clock_type'] ?? 'out'); ?>
                                            <?php if ($hi > 0): ?><span class="label-mono text-[9px] text-secondary">&rarr;</span><?php endif; ?>
                                            <span class="inline-flex px-2 py-1 rounded-xs label-mono text-[9px] <?php echo $clockTypeClass($htype); ?>"><?php echo $clockTypeLabel($htype); ?> <?php echo s((string) date('H:i', strtotime((string) ($hrow['clocked_at'] ?? 'now')))); ?></span>
                                        <?php endforeach; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($surface === 'reportes'): ?>
    <section class="bg-surface rounded-lg border border-secondary/10 shadow-xs p-6 space-y-4" aria-label="Mapa de jornadas y ausencias">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="font-display font-bold text-primary">Jornadas y ausencias</h2>
                <p class="text-sm text-secondary"><?php echo s(date('d/m/Y', strtotime((string) $heatmap['start']))); ?> – <?php echo s(date('d/m/Y', strtotime((string) $heatmap['end']))); ?></p>
            </div>
            <div class="flex items-center gap-2">
                <a href="router.php?view=fichador_reportes&amp;heatmap_start=<?php echo s($heatmapPrev); ?>" hx-get="router.php?view=fichador_reportes&amp;heatmap_start=<?php echo s($heatmapPrev); ?>" hx-target="#main-content" hx-push-url="true" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Seis meses anteriores</a>
                <?php if ($heatmapCanNext): ?>
                <a href="router.php?view=fichador_reportes&amp;heatmap_start=<?php echo s($heatmapNext); ?>" hx-get="router.php?view=fichador_reportes&amp;heatmap_start=<?php echo s($heatmapNext); ?>" hx-target="#main-content" hx-push-url="true" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Seis meses siguientes</a>
                <?php endif; ?>
            </div>
        </div>
        <div id="fichador-report-heatmap" class="overflow-x-auto" data-start="<?php echo s((string) $heatmap['start']); ?>" data-days="<?php echo s((string) json_encode($heatmap['days'], JSON_THROW_ON_ERROR)); ?>"></div>
        <div class="flex flex-wrap gap-x-5 gap-y-2 text-xs text-secondary" aria-label="Leyenda del mapa">
            <span>Trabajados: <?php echo (int) $heatmap['worked']; ?></span>
            <span>Ausencias comunicadas: <?php echo (int) $heatmap['absent']; ?></span>
            <span>Ambos registros: <?php echo (int) $heatmap['mixed']; ?></span>
            <span>Verde: trabajado · Ámbar: pendiente · Rojo: aprobada · Morado: ambos</span>
        </div>
    </section>
    <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
        <?php if ($canRequestAbsence): ?>
        <div class="bg-surface rounded-lg border border-secondary/10 shadow-xs p-6">
            <p class="label-mono text-secondary mb-3">Reporte de bajas y ausencias</p>
            <form hx-post="router.php?view=fichador_reportes&action=create_absence_report" hx-target="#main-content" hx-swap="innerHTML" class="space-y-3">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                    <select name="absence_type" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                        <option value="baja">Baja médica</option>
                        <option value="ausencia">Ausencia</option>
                        <option value="vacaciones">Vacaciones</option>
                        <option value="permiso">Permiso</option>
                    </select>
                    <input type="text" name="start_date" required data-core-datepicker data-core-datepicker-placeholder="Inicio" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                    <input type="text" name="end_date" required data-core-datepicker data-core-datepicker-placeholder="Fin" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <label class="text-xs text-secondary">Hora de inicio (opcional)<input type="text" name="start_time" data-core-datepicker data-core-datepicker-enable-time="true" data-core-datepicker-no-calendar="true" data-core-datepicker-alt-format="H:i" data-core-datepicker-value-format="H:i" placeholder="HH:mm" class="<?php echo s(ui_field_classes('text')); ?>"></label>
                    <label class="text-xs text-secondary">Hora de fin (opcional)<input type="text" name="end_time" data-core-datepicker data-core-datepicker-enable-time="true" data-core-datepicker-no-calendar="true" data-core-datepicker-alt-format="H:i" data-core-datepicker-value-format="H:i" placeholder="HH:mm" class="<?php echo s(ui_field_classes('text')); ?>"></label>
                </div>
                <p class="text-xs text-secondary">Deja ambas horas vacías para solicitar días completos.</p>
                <textarea name="notes" rows="2" placeholder="Detalle opcional" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden resize-none"></textarea>
                <div class="flex justify-end">
                    <button type="submit" class="px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase tracking-tight">Enviar reporte</button>
                </div>
            </form>
        </div>
        <?php endif; ?>

        <div class="bg-surface rounded-lg border border-secondary/10 shadow-xs overflow-hidden">
            <div class="px-4 py-3 border-b border-secondary/10 bg-neutral/20">
                <p class="label-mono text-[10px] text-secondary">Mis reportes</p>
            </div>
            <div class="max-h-[280px] overflow-auto">
                <table class="w-full text-left border-collapse min-w-[560px]">
                    <thead>
                        <tr class="bg-neutral/30 border-b border-secondary/10">
                            <th class="px-4 py-3 label-mono text-secondary">Tipo</th>
                            <th class="px-4 py-3 label-mono text-secondary">Rango</th>
                            <th class="px-4 py-3 label-mono text-secondary">Estado</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-secondary/10">
                        <?php if (empty($myAbsences)): ?>
                            <tr><td colspan="3" class="px-4 py-8 text-center label-mono text-[10px] text-secondary">Sin reportes todavía.</td></tr>
                        <?php else: ?>
                            <?php foreach ($myAbsences as $row): ?>
                                <?php $status = (string) ($row['status'] ?? 'pending'); ?>
                                <tr>
                                    <td class="px-4 py-3 label-mono text-[10px] text-primary"><?php echo s((string) ucfirst((string) ($row['absence_type'] ?? 'ausencia'))); ?></td>
                                    <td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo s(trim((string) ($row['start_date'] ?? '') . ' ' . (string) ($row['start_time'] ?? ''))) . ' - ' . s(trim((string) ($row['end_date'] ?? '') . ' ' . (string) ($row['end_time'] ?? ''))); ?></td>
                                    <td class="px-4 py-3"><span class="inline-flex px-2 py-1 rounded-xs label-mono text-[9px] <?php echo $statusClass($status); ?>"><?php echo s($status); ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php if ($myMonthlyStatements !== []): ?>
    <div class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-3">
        <p class="label-mono text-secondary">Copias mensuales de tiempo parcial</p>
        <?php foreach ($myMonthlyStatements as $statement): ?>
        <div class="flex flex-wrap items-center gap-3 text-sm border-t border-secondary/10 pt-3">
            <span><?php echo s((string) $statement['work_month']); ?> · Ordinarias <?php echo (int) $statement['ordinary_minutes']; ?> min · Complementarias <?php echo (int) $statement['complementary_minutes']; ?> min</span>
            <span class="text-secondary"><?php echo !empty($statement['is_current']) ? (!empty($statement['acknowledged_at']) ? 'Recepción confirmada' : 'Copia disponible') : 'Revisión pendiente por cambios en el registro'; ?></span>
            <?php if (!empty($statement['is_current']) && empty($statement['acknowledged_at'])): ?>
            <form hx-post="router.php?view=fichador_reportes&amp;action=monthly_ack_report" hx-target="#main-content" hx-swap="innerHTML">
                <input type="hidden" name="op" value="acknowledge"><input type="hidden" name="work_month" value="<?php echo s((string) $statement['work_month']); ?>">
                <button type="submit" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Confirmar recepción de copia</button>
            </form>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <?php endif; ?>

</div>

<script>
(function () {
    // Helpers globales: el listener delegado se registra UNA vez en document
    // (HTMX reemplaza #main-content en cada navegación) y siempre re-consulta
    // el DOM vigente por id, nunca guarda referencias a nodos viejos.
    window.__fichadorGeo = window.__fichadorGeo || { lastPos: null, lastAt: 0 };

    const showGeoError = (message) => {
        const box = document.getElementById('fichador-geo-error');
        if (!box) return;
        const p = box.querySelector('p');
        if (p) p.textContent = message;
        box.classList.remove('hidden');
    };
    const clearGeoError = () => {
        const box = document.getElementById('fichador-geo-error');
        if (box) box.classList.add('hidden');
    };
    const setGeoStatus = (message, tone = 'secondary') => {
        const box = document.getElementById('fichador-geo-status');
        if (!box) return;
        const p = box.querySelector('p');
        if (!p) return;
        p.textContent = message;
        p.classList.remove('text-secondary', 'text-red-700', 'text-emerald-700', 'text-amber-700');
        p.classList.add(tone === 'error' ? 'text-red-700' : (tone === 'ok' ? 'text-emerald-700' : (tone === 'warn' ? 'text-amber-700' : 'text-secondary')));
    };
    const setGeoFields = (form, latitude, longitude, accuracy) => {
        const timezone = Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC';
        const set = (name, value) => {
            const input = form.querySelector('input[name="' + name + '"]');
            if (input) input.value = value;
        };
        set('latitude', latitude);
        set('longitude', longitude);
        set('accuracy_meters', accuracy);
        set('timezone', timezone);
    };
    const geoErrorDetail = (geoError) => {
        let detail = 'No se pudo obtener tu ubicación. Revisa el permiso de ubicación del navegador y vuelve a intentar.';
        if (geoError && typeof geoError.code === 'number') {
            if (geoError.code === 1) {
                detail = 'Ubicación bloqueada por permisos. Pulsa el icono de candado/ajustes junto a la URL, permite «Ubicación» y recarga la página.';
            } else if (geoError.code === 2) {
                detail = 'No se pudo determinar la ubicación (GPS/red). Prueba de nuevo en unos segundos.';
            } else if (geoError.code === 3) {
                detail = 'Tiempo de espera agotado al obtener ubicación. Verifica señal GPS y vuelve a intentar.';
            }
        }
        return detail;
    };
    const requestPosition = (onOk, onErr) => {
        navigator.geolocation.getCurrentPosition(
            (position) => {
                window.__fichadorGeo.lastPos = position;
                window.__fichadorGeo.lastAt = Date.now();
                onOk(position);
            },
            onErr,
            { enableHighAccuracy: true, timeout: 15000, maximumAge: 60000 }
        );
    };
    const continueClockSubmit = (form) => {
        window.setTimeout(() => {
            if (!form || !document.body.contains(form)) return;
            form.requestSubmit();
        }, 0);
    };

    // Preflight en cada carga de la vista: si la geolocalización es obligatoria,
    // se solicita YA la ubicación para que el navegador muestre el diálogo de
    // permiso al entrar (antes solo se pedía al pulsar fichar, y si HTMX ganaba
    // la carrera el POST salía sin coordenadas y sin diálogo visible).
    const preflight = () => {
        const anyForm = document.querySelector('.clock-form');
        if (!anyForm) return;
        const geoRequired = anyForm.dataset.geoRequired === '1';
        const geoReason = anyForm.dataset.geoReason || (geoRequired ? 'required' : 'optional');
        const geoRequiredMessage = geoReason === 'geofence'
            ? 'La ubicación es obligatoria porque la geocerca de oficina está activa.'
            : 'La ubicación es obligatoria para poder fichar.';
        if (!geoRequired) {
            setGeoStatus('No se solicita ubicación para fichar.', 'secondary');
            return;
        }
        if (!('geolocation' in navigator)) {
            setGeoStatus('Este navegador no soporta geolocalización.', geoRequired ? 'error' : 'warn');
            return;
        }
        if (!window.isSecureContext) {
            setGeoStatus('La página no se sirve en contexto seguro (HTTPS o localhost): el navegador NO mostrará el diálogo de ubicación. Abre la app por HTTPS.', geoRequired ? 'error' : 'warn');
            if (geoRequired) {
                showGeoError(geoRequiredMessage + ' Además, el navegador requiere HTTPS (o localhost) para entregar la ubicación.');
            }
            return;
        }
        setGeoStatus('Solicitando permiso de ubicación al navegador…', 'warn');
        requestPosition(
            (position) => {
                const accuracy = Number(position?.coords?.accuracy ?? NaN);
                setGeoStatus('Permiso de ubicación concedido. Precisión actual: ' + (Number.isFinite(accuracy) ? Math.round(accuracy) + 'm' : 'desconocida') + '.', 'ok');
            },
            (geoError) => {
                setGeoStatus(geoErrorDetail(geoError), 'error');
            }
        );
    };

    if (!window.__fichadorClockGeoBound) {
        window.__fichadorClockGeoBound = true;
        // Captura en document: se ejecuta ANTES que el listener de HTMX en el
        // form, así stopPropagation frena el POST hasta tener coordenadas.
        document.addEventListener('submit', function (event) {
            const form = event.target && event.target.closest ? event.target.closest('form.clock-form') : null;
            if (!form) return;

            if (form.dataset.geoReady === '1') {
                form.dataset.geoReady = '';
                return; // dejar pasar hacia HTMX
            }

            event.preventDefault();
            event.stopPropagation();
            clearGeoError();
            setGeoFields(form, '', '', '');
            const geoRequired = form.dataset.geoRequired === '1';
            const geoReason = form.dataset.geoReason || (geoRequired ? 'required' : 'optional');
            const maxAccuracy = Number(form.dataset.maxAccuracy || '0');
            const geoRequiredMessage = geoReason === 'geofence'
                ? 'La ubicación es obligatoria porque la geocerca de oficina está activa.'
                : 'La ubicación es obligatoria para poder fichar.';

            const submitWithPosition = (position) => {
                const accuracy = Number(position?.coords?.accuracy ?? NaN);
                if (geoRequired && Number.isFinite(accuracy) && maxAccuracy > 0 && accuracy > maxAccuracy) {
                    showGeoError(geoRequiredMessage + ' Precisión insuficiente para fichar: ' + Math.round(accuracy) + 'm. Máximo permitido: ' + maxAccuracy + 'm.');
                    setGeoStatus('Precisión GPS insuficiente (' + Math.round(accuracy) + 'm).', 'error');
                    return;
                }
                setGeoFields(
                    form,
                    String(position.coords.latitude ?? ''),
                    String(position.coords.longitude ?? ''),
                    String(position.coords.accuracy ?? '')
                );
                setGeoStatus(Number.isFinite(accuracy) ? ('Ubicación lista. Precisión estimada: ' + Math.round(accuracy) + 'm.') : 'Ubicación lista para enviar.', 'ok');
                form.dataset.geoReady = '1';
                continueClockSubmit(form);
            };
            const submitWithoutPosition = (statusMsg) => {
                setGeoStatus(statusMsg, 'warn');
                form.dataset.geoReady = '1';
                continueClockSubmit(form);
            };

            if (!geoRequired) {
                submitWithoutPosition('Fichaje sin ubicación por configuración.');
                return;
            }

            if (!('geolocation' in navigator) || !window.isSecureContext) {
                if (geoRequired) {
                    showGeoError(geoRequiredMessage + ' Tu navegador no permite geolocalización en este contexto. Usa HTTPS o localhost.');
                    setGeoStatus('Ubicación no disponible en este navegador/contexto.', 'error');
                    return;
                }
                submitWithoutPosition('Ubicación no disponible, pero permitida por configuración.');
                return;
            }

            // Reutiliza la posición del preflight si tiene menos de 60s.
            const cached = window.__fichadorGeo.lastPos;
            if (cached && (Date.now() - window.__fichadorGeo.lastAt) < 60000) {
                submitWithPosition(cached);
                return;
            }

            requestPosition(submitWithPosition, (geoError) => {
                setGeoFields(form, '', '', '');
                if (geoRequired) {
                    const detail = geoErrorDetail(geoError);
                    showGeoError(geoRequiredMessage + ' ' + detail);
                    setGeoStatus(detail, 'error');
                    return;
                }
                submitWithoutPosition('No se obtuvo ubicación, pero se permite fichar sin GPS por configuración.');
            });
        }, true);
    }

    preflight();

    const heatContainer = document.getElementById('fichador-report-heatmap');
    if (heatContainer) {
        const cssId = 'fichador-cal-heatmap-css';
        if (!document.getElementById(cssId)) {
            const css = document.createElement('link');
            css.id = cssId;
            css.rel = 'stylesheet';
            css.href = <?php echo json_encode($heatmapAssetUrl('assets/vendor/cal-heatmap/cal-heatmap.css?v=1'), JSON_HEX_TAG | JSON_HEX_AMP); ?>;
            document.head.appendChild(css);
        }
        const loadScript = (id, url) => new Promise((resolve, reject) => {
            const existing = document.getElementById(id);
            if (existing?.dataset.loaded === '1') { resolve(); return; }
            const script = existing || document.createElement('script');
            if (!existing) {
                script.id = id;
                script.src = url;
            }
            script.addEventListener('load', () => { script.dataset.loaded = '1'; resolve(); }, {once: true});
            script.addEventListener('error', reject, {once: true});
            if (!existing) document.head.appendChild(script);
        });
        if (!window.__fichadorHeatmapAssets) {
            window.__fichadorHeatmapAssets = (typeof window.CalHeatmap === 'function'
                ? Promise.resolve()
                : loadScript('fichador-cal-heatmap-d3', <?php echo json_encode($heatmapAssetUrl('assets/vendor/cal-heatmap/d3.min.js?v=1'), JSON_HEX_TAG | JSON_HEX_AMP); ?>)
                    .then(() => loadScript('fichador-cal-heatmap-lib', <?php echo json_encode($heatmapAssetUrl('assets/vendor/cal-heatmap/cal-heatmap.min.js?v=1'), JSON_HEX_TAG | JSON_HEX_AMP); ?>)));
        }
        window.__fichadorHeatmapAssets.then(() => {
            if (!heatContainer.isConnected || typeof window.CalHeatmap !== 'function') return;
            const days = JSON.parse(heatContainer.dataset.days || '{}');
            const source = {};
            Object.entries(days).forEach(([day, value]) => {
                const timestamp = Math.floor(new Date(day + 'T00:00:00').getTime() / 1000);
                if (Number.isFinite(timestamp)) source[timestamp] = Number(value);
            });
            const chart = new window.CalHeatmap();
            chart.paint({
                itemSelector: heatContainer,
                date: {start: new Date(heatContainer.dataset.start + 'T00:00:00'), timezone: 'Europe/Madrid'},
                range: 6,
                domain: {type: 'month', gutter: 8},
                subDomain: {type: 'day', radius: 2, width: 12, height: 12, gutter: 2},
                scale: {color: {type: 'threshold', range: ['#16a34a', '#d97706', '#dc2626', '#9333ea'], domain: [2, 3, 4]}},
                data: {source, type: 'json'},
            });
        }).catch(() => {
            if (heatContainer.isConnected) heatContainer.textContent = 'No se pudo cargar el mapa de días.';
            window.__fichadorHeatmapAssets = null;
        });
    }

})();
</script>
