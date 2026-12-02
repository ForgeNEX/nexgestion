<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/fichador/views/admin.php - Submenú administrativo del módulo fichador
if (is_file(__DIR__ . '/../../../db.php')) {
    require_once __DIR__ . '/../../../db.php'; // core real; en preview el router ya provee $pdo
}
require_once __DIR__ . '/../actions/_schema.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!function_exists('fichador_admin_table_columns')) {
    function fichador_admin_table_columns(PDO $pdo, string $table): array
    {
        try {
            $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'sqlite') {
                $stmt = $pdo->query('PRAGMA table_info(' . $table . ')');
                $rows = $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
                $columns = [];
                foreach ($rows as $row) {
                    $name = strtolower(trim((string) ($row['name'] ?? '')));
                    if ($name !== '') {
                        $columns[] = $name;
                    }
                }
                return $columns;
            }

            $stmt = $pdo->prepare('SELECT COLUMN_NAME FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = :table');
            $stmt->execute([':table' => $table]);
            $rows = $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
            return array_values(array_filter(array_map(static fn ($value): string => strtolower(trim((string) $value)), $rows)));
        } catch (Throwable $e) {
            return [];
        }
    }
}

if (!function_exists('fichador_admin_split_name')) {
    function fichador_admin_split_name(string $fullName): array
    {
        $fullName = trim(preg_replace('/\s+/', ' ', $fullName) ?? '');
        if ($fullName === '') {
            return ['', ''];
        }
        $parts = preg_split('/\s+/', $fullName) ?: [];
        if (count($parts) <= 1) {
            return [$fullName, ''];
        }
        $firstName = (string) array_shift($parts);
        return [$firstName, trim(implode(' ', $parts))];
    }
}

if (!function_exists('fichador_admin_guess_document_type')) {
    function fichador_admin_guess_document_type(string $document): string
    {
        $document = strtoupper(trim($document));
        return preg_match('/^[XYZ]/', $document) ? 'nie' : 'dni';
    }
}

fichador_ensure_schema($pdo);

$userId = isset($current_user_id) ? (int) $current_user_id : (int) ($_SESSION['user_id'] ?? 0);
$groupId = isset($current_group_id) ? (int) $current_group_id : (int) ($_SESSION['group_id'] ?? 0);
$canManage = isset($gestor_modulos) && method_exists($gestor_modulos, 'tienePermiso')
    ? $gestor_modulos->tienePermiso('fichador', 'fichador_admin.gestionar', $groupId)
    : false;
// Preview standalone (sin core): no existe $gestor_modulos; se opera como gestor.
if (!isset($gestor_modulos) && !is_file(__DIR__ . '/../../../auth.php')) {
    $canManage = true;
}

if (!$canManage) {
    ?>
    <div class="animate-in fade-in slide-in-from-bottom-2 duration-500">
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-red-700">No tienes permisos para la administración de fichador.</p>
        </div>
    </div>
    <?php
    return;
}

$actionOk = null;
$actionError = null;
$kioskResult = [];
if (isset($module_action_result) && is_array($module_action_result)) {
    $actionOk = $module_action_result['ok'] ?? false;
    $actionError = $module_action_result['error'] ?? null;
    $kioskResult = is_array($module_action_result['meta'] ?? null) ? $module_action_result['meta'] : [];
}

$settings = [
    'crm_clock_enabled' => 1,
    'kiosk_clock_enabled' => 0,
    'geolocation_required' => 0,
    'workday_start' => '09:00',
    'workday_end' => '18:00',
    'tolerance_minutes' => 10,
    'max_accuracy_meters' => 150,
    'geofence_enabled' => 0,
    'geofence_center_lat' => '',
    'geofence_center_lng' => '',
    'geofence_radius_meters' => 150,
    'auto_close_enabled' => 0,
    'auto_close_time' => '23:40',
    'auto_close_days_back' => 2,
    'last_auto_close_date' => null,
];
$pendingAbsences = [];
$recentAbsences = [];
$staffRows = [];
$kioskPublicAlias = 'fichador/kiosco';
$kioskPublicActive = false;
if (($_GET['section'] ?? '') === 'cumplimiento') {
    try {
        $aliasStmt = $pdo->prepare('SELECT alias_path, is_enabled FROM public_route_aliases WHERE module_slug = :slug AND endpoint_id = :endpoint_id LIMIT 1');
        $aliasStmt->execute([':slug' => 'fichador', ':endpoint_id' => 'kiosco']);
        $publicRoute = $aliasStmt->fetch(PDO::FETCH_ASSOC);
        if (is_array($publicRoute)) {
            $kioskPublicAlias = (string) ($publicRoute['alias_path'] ?? $kioskPublicAlias);
            $kioskPublicActive = (int) ($publicRoute['is_enabled'] ?? 0) === 1;
        }
    } catch (Throwable $e) {
        $kioskPublicActive = false;
    }
}
$usersOptions = [];
$scheduleRows = [];
$shiftRows = [];
$dailySummaryRows = [];
$pendingCloseDays = [];
$auditRows = [];
$chainIssues = [];
$auditEntityOptions = [];
$auditActorOptions = [];
$auditPagination = [
    'page' => 1,
    'per_page' => 25,
    'total' => 0,
    'pages' => 1,
];
$auditFilters = [
    'from' => '',
    'to' => '',
    'actor_id' => 0,
    'entity' => '',
];
$firstUseSummary = [
    'schedules' => 0,
    'staff_total' => 0,
    'staff_with_schedule' => 0,
    'shifts_future' => 0,
    'entries_hash_pending' => 0,
    'entries_chain_issues' => 0,
];
$dailyKpis = [
    'staff_active' => 0,
    'clocked_in' => 0,
    'planned_today' => 0,
    'missing_clock_out' => 0,
];
$closuresUserId = (int) ($_GET['closures_user_id'] ?? 0);
$absenceStatusCounts = ['pending' => 0, 'approved' => 0, 'rejected' => 0];
$auditDaily = [];
$workedPlannedDaily = [];
$scheduleActiveCounts = ['active' => 0, 'inactive' => 0];

try {
    $auditFilters['from'] = trim((string) ($_GET['audit_from'] ?? ''));
    $auditFilters['to'] = trim((string) ($_GET['audit_to'] ?? ''));
    $auditFilters['actor_id'] = (int) ($_GET['audit_actor_id'] ?? 0);
    $auditFilters['entity'] = trim((string) ($_GET['audit_entity'] ?? ''));
    if ($auditFilters['from'] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $auditFilters['from'])) {
        $auditFilters['from'] = '';
    }
    if ($auditFilters['to'] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $auditFilters['to'])) {
        $auditFilters['to'] = '';
    }
    $auditPagination['page'] = max(1, (int) ($_GET['audit_page'] ?? 1));
    $requestedPerPage = (int) ($_GET['audit_per_page'] ?? $auditPagination['per_page']);
    $auditPagination['per_page'] = in_array($requestedPerPage, [25, 50, 100], true) ? $requestedPerPage : 25;

    $settingsStmt = $pdo->query('
        SELECT crm_clock_enabled, kiosk_clock_enabled, geolocation_required, workday_start, workday_end, tolerance_minutes,
               max_accuracy_meters, geofence_enabled, geofence_center_lat, geofence_center_lng, geofence_radius_meters,
               auto_close_enabled, auto_close_time, auto_close_days_back, last_auto_close_date
        FROM time_clock_settings
        ORDER BY id ASC
        LIMIT 1
    ');
    $settingsRow = $settingsStmt ? $settingsStmt->fetch(PDO::FETCH_ASSOC) : null;
    if (is_array($settingsRow)) {
        $settings['crm_clock_enabled'] = (int) ($settingsRow['crm_clock_enabled'] ?? 1);
        $settings['kiosk_clock_enabled'] = (int) ($settingsRow['kiosk_clock_enabled'] ?? 0);
        $settings['geolocation_required'] = (int) ($settingsRow['geolocation_required'] ?? 0);
        $settings['workday_start'] = (string) ($settingsRow['workday_start'] ?? '09:00');
        $settings['workday_end'] = (string) ($settingsRow['workday_end'] ?? '18:00');
        $settings['tolerance_minutes'] = (int) ($settingsRow['tolerance_minutes'] ?? 10);
        $settings['max_accuracy_meters'] = (int) ($settingsRow['max_accuracy_meters'] ?? 150);
        $settings['geofence_enabled'] = (int) ($settingsRow['geofence_enabled'] ?? 0);
        $settings['geofence_center_lat'] = ($settingsRow['geofence_center_lat'] ?? null) !== null ? (string) $settingsRow['geofence_center_lat'] : '';
        $settings['geofence_center_lng'] = ($settingsRow['geofence_center_lng'] ?? null) !== null ? (string) $settingsRow['geofence_center_lng'] : '';
        $settings['geofence_radius_meters'] = (int) ($settingsRow['geofence_radius_meters'] ?? 150);
        $settings['auto_close_enabled'] = (int) ($settingsRow['auto_close_enabled'] ?? 0);
        $settings['auto_close_time'] = (string) ($settingsRow['auto_close_time'] ?? '23:40');
        $settings['auto_close_days_back'] = (int) ($settingsRow['auto_close_days_back'] ?? 2);
        $settings['last_auto_close_date'] = $settingsRow['last_auto_close_date'] ?? null;
    }

    $pendingStmt = $pdo->prepare('
        SELECT a.id, a.user_id, a.absence_type, a.start_date, a.start_time, a.end_date, a.end_time, a.status, a.notes, a.created_at,
               u.name AS user_name, u.email AS user_email
        FROM time_clock_absences a
        LEFT JOIN users u ON u.id = a.user_id
        WHERE a.status = :status
        ORDER BY a.created_at ASC, a.id ASC
        LIMIT 100
    ');
    $pendingStmt->execute([':status' => 'pending']);
    $pendingAbsences = $pendingStmt->fetchAll(PDO::FETCH_ASSOC);

    $recentStmt = $pdo->query('
        SELECT a.id, a.absence_type, a.start_date, a.start_time, a.end_date, a.end_time, a.status, u.name AS user_name
        FROM time_clock_absences a
        LEFT JOIN users u ON u.id = a.user_id
        ORDER BY a.created_at DESC, a.id DESC
        LIMIT 30
    ');
    $recentAbsences = $recentStmt ? $recentStmt->fetchAll(PDO::FETCH_ASSOC) : [];

    $userColumns = fichador_admin_table_columns($pdo, 'users');
    $userSelect = ['id', 'name', 'email'];
    foreach (['document_id', 'address'] as $optionalColumn) {
        if (in_array($optionalColumn, $userColumns, true)) {
            $userSelect[] = $optionalColumn;
        }
    }
    $usersStmt = $pdo->query('SELECT ' . implode(', ', $userSelect) . ' FROM users ORDER BY name ASC LIMIT 500');
    $usersOptions = $usersStmt ? $usersStmt->fetchAll(PDO::FETCH_ASSOC) : [];
    foreach ($usersOptions as &$userOption) {
        $fullName = (string) ($userOption['name'] ?? '');
        [$prefillFirstName, $prefillSurnames] = fichador_admin_split_name($fullName);
        $document = strtoupper(trim((string) ($userOption['document_id'] ?? '')));
        $userOption['prefill_legal_first_name'] = $prefillFirstName;
        $userOption['prefill_legal_surnames'] = $prefillSurnames;
        $userOption['prefill_legal_document_number'] = $document;
        $userOption['prefill_legal_document_type'] = $document !== '' ? fichador_admin_guess_document_type($document) : 'dni';
        $userOption['prefill_contact_email'] = (string) ($userOption['email'] ?? '');
        $userOption['prefill_address_line1'] = trim((string) ($userOption['address'] ?? ''));
        $userOption['prefill_address_country_code'] = 'ES';
    }
    unset($userOption);

    $scheduleStmt = $pdo->query('
        SELECT id, name, start_time, end_time, split_start_time, split_end_time, break_minutes, break_is_paid, intervals_json, tolerance_minutes, is_night_shift, is_active
        FROM time_clock_schedules
        ORDER BY is_active DESC, name ASC, id ASC
        LIMIT 200
    ');
    $scheduleRows = $scheduleStmt ? $scheduleStmt->fetchAll(PDO::FETCH_ASSOC) : [];
    $firstUseSummary['schedules'] = count($scheduleRows);

    $staffStmt = $pdo->query('
        SELECT s.user_id, s.employee_code, s.team_name, s.contract_type, s.is_part_time, s.employment_status, s.weekly_hours, s.start_date, s.end_date, s.notes, s.schedule_id,
               s.legal_first_name, s.legal_surnames, s.legal_document_type, s.legal_document_number,
               s.contact_email, s.address_line1, s.address_postal_code, s.address_locality, s.address_country_code,
               u.name AS user_name, u.email AS user_email,
               sc.name AS schedule_name, sc.start_time AS schedule_start, sc.end_time AS schedule_end
        FROM time_clock_staff s
        LEFT JOIN users u ON u.id = s.user_id
        LEFT JOIN time_clock_schedules sc ON sc.id = s.schedule_id
        ORDER BY COALESCE(u.name, ""), s.user_id
        LIMIT 500
    ');
    $staffRows = $staffStmt ? $staffStmt->fetchAll(PDO::FETCH_ASSOC) : [];
    $firstUseSummary['staff_total'] = count($staffRows);
    foreach ($staffRows as $sr) {
        if ((int) ($sr['schedule_id'] ?? 0) > 0) {
            $firstUseSummary['staff_with_schedule']++;
        }
    }

    $shiftStmt = $pdo->query('
        SELECT sh.user_id, sh.work_date, sh.planned_start, sh.planned_end, sh.status, sh.notes,
               u.name AS user_name,
               sc.name AS schedule_name
        FROM time_clock_shifts sh
        LEFT JOIN users u ON u.id = sh.user_id
        LEFT JOIN time_clock_schedules sc ON sc.id = sh.schedule_id
        ORDER BY sh.work_date DESC, COALESCE(u.name, "")
        LIMIT 120
    ');
    $shiftRows = $shiftStmt ? $shiftStmt->fetchAll(PDO::FETCH_ASSOC) : [];
    $todayYmd = date('Y-m-d');
    foreach ($shiftRows as $sh) {
        $d = (string) ($sh['work_date'] ?? '');
        if ($d !== '' && $d >= $todayYmd) {
            $firstUseSummary['shifts_future']++;
        }
    }

    $summarySql = '
        SELECT ds.work_date, ds.user_id, ds.planned_minutes, ds.worked_minutes, ds.late_minutes, ds.extra_minutes, ds.night_minutes, ds.is_incomplete, ds.shift_status, ds.closed_at,
               u.name AS user_name
        FROM time_clock_daily_summary ds
        LEFT JOIN users u ON u.id = ds.user_id
    ' . ($closuresUserId > 0 ? ' WHERE ds.user_id = :closures_user_id ' : '') . '
        ORDER BY ds.work_date DESC, COALESCE(u.name, "")
        LIMIT 200
    ';
    $summaryStmt = $pdo->prepare($summarySql);
    if ($closuresUserId > 0) {
        $summaryStmt->bindValue(':closures_user_id', $closuresUserId, PDO::PARAM_INT);
    }
    $summaryStmt->execute();
    $dailySummaryRows = $summaryStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $todayExpr = $driver === 'sqlite' ? "DATE('now')" : "CURDATE()";
    $pendingStmt = $pdo->query("
        SELECT DISTINCT DATE(e.clocked_at) AS work_date
        FROM time_clock_entries e
        LEFT JOIN time_clock_daily_summary ds ON ds.user_id = e.user_id AND ds.work_date = DATE(e.clocked_at)
        WHERE DATE(e.clocked_at) < {$todayExpr} AND ds.id IS NULL
        ORDER BY work_date DESC
        LIMIT 30
    ");
    $pendingCloseDays = $pendingStmt ? $pendingStmt->fetchAll(PDO::FETCH_ASSOC) : [];

    $hashPendingStmt = $pdo->query("
        SELECT COUNT(*)
        FROM time_clock_entries
        WHERE chain_hash IS NULL OR chain_hash = ''
    ");
    $firstUseSummary['entries_hash_pending'] = (int) ($hashPendingStmt ? $hashPendingStmt->fetchColumn() : 0);

    $chainRowsStmt = $pdo->query("
        SELECT id, user_id, legal_name_snapshot, legal_document_snapshot, legal_identity_version, hash_version,
               clock_type, entry_source, kiosk_device_id, recorded_by, clocked_at, timezone, latitude, longitude, accuracy_meters, source_ip, user_agent, notes, created_at, chain_prev_hash, chain_hash
        FROM time_clock_entries
        ORDER BY id ASC
    ");
    $prevHash = '';
    $chainIssueCount = 0;
    while ($chainRowsStmt && ($entry = $chainRowsStmt->fetch(PDO::FETCH_ASSOC))) {
        $expected = fichador_chain_hash_from_row($entry, $prevHash !== '' ? $prevHash : null);
        $storedPrev = (string) ($entry['chain_prev_hash'] ?? '');
        $storedHash = (string) ($entry['chain_hash'] ?? '');
        if ($storedPrev !== $prevHash || $storedHash !== $expected) {
            $chainIssueCount++;
            if (count($chainIssues) < 100) {
                $chainIssues[] = [
                    'id' => (int) ($entry['id'] ?? 0),
                    'clocked_at' => (string) ($entry['clocked_at'] ?? ''),
                    'clock_type' => (string) ($entry['clock_type'] ?? ''),
                ];
            }
        }
        $prevHash = $expected;
    }
    $firstUseSummary['entries_chain_issues'] = $chainIssueCount;

    $auditEntityStmt = $pdo->query("
        SELECT DISTINCT entity_type
        FROM time_clock_audit_log
        WHERE entity_type IS NOT NULL AND entity_type <> ''
        ORDER BY entity_type ASC
        LIMIT 200
    ");
    $auditEntityOptions = $auditEntityStmt ? ($auditEntityStmt->fetchAll(PDO::FETCH_COLUMN) ?: []) : [];

    $auditActorStmt = $pdo->query("
        SELECT DISTINCT al.performed_by, u.name
        FROM time_clock_audit_log al
        LEFT JOIN users u ON u.id = al.performed_by
        WHERE al.performed_by IS NOT NULL
        ORDER BY COALESCE(u.name, ''), al.performed_by
        LIMIT 300
    ");
    $auditActorOptions = $auditActorStmt ? ($auditActorStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];

    $auditWhere = [];
    $auditParams = [];
    if ($auditFilters['from'] !== '') {
        $auditWhere[] = 'DATE(al.performed_at) >= :audit_from';
        $auditParams[':audit_from'] = $auditFilters['from'];
    }
    if ($auditFilters['to'] !== '') {
        $auditWhere[] = 'DATE(al.performed_at) <= :audit_to';
        $auditParams[':audit_to'] = $auditFilters['to'];
    }
    if ($auditFilters['actor_id'] > 0) {
        $auditWhere[] = 'al.performed_by = :audit_actor_id';
        $auditParams[':audit_actor_id'] = $auditFilters['actor_id'];
    }
    if ($auditFilters['entity'] !== '') {
        $auditWhere[] = 'al.entity_type = :audit_entity';
        $auditParams[':audit_entity'] = $auditFilters['entity'];
    }
    $auditCountSql = "
        SELECT COUNT(*)
        FROM time_clock_audit_log al
    ";
    if (!empty($auditWhere)) {
        $auditCountSql .= ' WHERE ' . implode(' AND ', $auditWhere);
    }
    $auditCountStmt = $pdo->prepare($auditCountSql);
    $auditCountStmt->execute($auditParams);
    $auditPagination['total'] = (int) ($auditCountStmt->fetchColumn() ?: 0);
    $auditPagination['pages'] = max(1, (int) ceil($auditPagination['total'] / $auditPagination['per_page']));
    if ($auditPagination['page'] > $auditPagination['pages']) {
        $auditPagination['page'] = $auditPagination['pages'];
    }
    $auditOffset = ($auditPagination['page'] - 1) * $auditPagination['per_page'];

    $auditSql = "
        SELECT al.entity_type, al.entity_id, al.action, al.reason, al.performed_at, u.name AS performed_by_name
        FROM time_clock_audit_log al
        LEFT JOIN users u ON u.id = al.performed_by
    ";
    if (!empty($auditWhere)) {
        $auditSql .= ' WHERE ' . implode(' AND ', $auditWhere);
    }
    $auditSql .= ' ORDER BY al.performed_at DESC, al.id DESC LIMIT :audit_limit OFFSET :audit_offset';
    $auditStmt = $pdo->prepare($auditSql);
    foreach ($auditParams as $k => $v) {
        if ($k === ':audit_actor_id') {
            $auditStmt->bindValue($k, (int) $v, PDO::PARAM_INT);
        } else {
            $auditStmt->bindValue($k, (string) $v, PDO::PARAM_STR);
        }
    }
    $auditStmt->bindValue(':audit_limit', (int) $auditPagination['per_page'], PDO::PARAM_INT);
    $auditStmt->bindValue(':audit_offset', (int) $auditOffset, PDO::PARAM_INT);
    $auditStmt->execute();
    $auditRows = $auditStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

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

    $todayDateKpi = date('Y-m-d');
    $plannedKpiStmt = $pdo->prepare('SELECT COUNT(*) FROM time_clock_shifts WHERE work_date = :work_date');
    $plannedKpiStmt->execute([':work_date' => $todayDateKpi]);
    $dailyKpis['planned_today'] = (int) $plannedKpiStmt->fetchColumn();

    // Jornadas de días ANTERIORES cuyo último evento no fue 'out' (olvidos de salida).
    $missingKpiStmt = $pdo->prepare("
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
    $missingKpiStmt->execute([':today' => $todayDateKpi]);
    $dailyKpis['missing_clock_out'] = (int) $missingKpiStmt->fetchColumn();

    // --- Datos para el dashboard de Resumen (gráficos) ---
    $absenceStatusStmt = $pdo->query('SELECT status, COUNT(*) AS n FROM time_clock_absences GROUP BY status');
    foreach (($absenceStatusStmt ? $absenceStatusStmt->fetchAll(PDO::FETCH_ASSOC) : []) as $asr) {
        $stKey = (string) ($asr['status'] ?? 'pending');
        if (isset($absenceStatusCounts[$stKey])) {
            $absenceStatusCounts[$stKey] = (int) ($asr['n'] ?? 0);
        }
    }

    foreach ($scheduleRows as $sc) {
        if ((int) ($sc['is_active'] ?? 1) === 1) {
            $scheduleActiveCounts['active']++;
        } else {
            $scheduleActiveCounts['inactive']++;
        }
    }

    $trendFrom = date('Y-m-d', strtotime('-13 days'));
    for ($di = 0; $di < 14; $di++) {
        $d = date('Y-m-d', strtotime($trendFrom . ' +' . $di . ' days'));
        $auditDaily[$d] = 0;
        $workedPlannedDaily[$d] = ['planned' => 0, 'worked' => 0];
    }

    $auditDailyStmt = $pdo->prepare('
        SELECT DATE(performed_at) AS d, COUNT(*) AS n
        FROM time_clock_audit_log
        WHERE DATE(performed_at) >= :from_date
        GROUP BY DATE(performed_at)
    ');
    $auditDailyStmt->execute([':from_date' => $trendFrom]);
    foreach ($auditDailyStmt->fetchAll(PDO::FETCH_ASSOC) as $adr) {
        $d = (string) ($adr['d'] ?? '');
        if (isset($auditDaily[$d])) {
            $auditDaily[$d] = (int) ($adr['n'] ?? 0);
        }
    }

    $wpDailyStmt = $pdo->prepare('
        SELECT work_date, SUM(planned_minutes) AS planned, SUM(worked_minutes) AS worked
        FROM time_clock_daily_summary
        WHERE work_date >= :from_date
        GROUP BY work_date
    ');
    $wpDailyStmt->execute([':from_date' => $trendFrom]);
    foreach ($wpDailyStmt->fetchAll(PDO::FETCH_ASSOC) as $wpr) {
        $d = (string) ($wpr['work_date'] ?? '');
        if (isset($workedPlannedDaily[$d])) {
            $workedPlannedDaily[$d] = [
                'planned' => (int) ($wpr['planned'] ?? 0),
                'worked' => (int) ($wpr['worked'] ?? 0),
            ];
        }
    }
} catch (PDOException $e) {
    $actionError = 'No se pudo cargar la administración de fichador.';
    error_log('Error en fichador admin: ' . $e->getMessage());
}

$statusClass = function (string $status): string {
    return match ($status) {
        'approved' => 'bg-emerald-500/10 text-emerald-700',
        'rejected' => 'bg-red-500/10 text-red-700',
        default => 'bg-amber-500/10 text-amber-700',
    };
};

$sections = ['resumen', 'rrhh', 'cierres', 'incidencias', 'auditoria', 'cumplimiento', 'integraciones'];
$currentSection = strtolower(trim((string) ($_GET['section'] ?? 'resumen')));
if (!in_array($currentSection, $sections, true)) {
    $currentSection = 'resumen';
}
// Tras guardar/borrar dentro de un acordeón de RRHH, se reabre el mismo para que el
// usuario vea el resultado en el sitio (si no, todo volvía a quedar colapsado y
// parecía que la edición no se había guardado).
$openAccordions = array_filter(array_map('trim', explode(',', strtolower((string) ($_GET['open'] ?? '')))));
$isAccordionOpen = static fn (string $key): bool => in_array($key, $openAccordions, true);
?>

<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6">
    <?php if ($actionOk === true): ?>
        <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-emerald-700">Operación administrativa ejecutada correctamente.</p>
        </div>
    <?php elseif ($actionError): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-red-700"><?php echo s((string) $actionError); ?></p>
        </div>
    <?php endif; ?>

    <div>
        <p class="label-mono text-secondary mb-1">Control horario</p>
        <h2 class="text-3xl font-display font-bold tracking-tight text-primary uppercase">Fichador · Administración</h2>
    </div>

    <div class="flex flex-wrap items-center gap-2">
        <?php
            $tabs = [
                'resumen' => 'Resumen',
                'rrhh' => 'RRHH',
                'cierres' => 'Cierres',
                'incidencias' => 'Incidencias',
                'auditoria' => 'Auditoría',
                'cumplimiento' => 'Configuración',
                'integraciones' => 'Integraciones',
            ];
            foreach ($tabs as $key => $label):
                $isActive = $currentSection === $key;
        ?>
            <button
                hx-get="router.php?view=fichador_admin&section=<?php echo s($key); ?>"
                hx-target="#main-content"
                class="px-3 py-1.5 rounded-xs label-mono text-[9px] border <?php echo $isActive ? 'bg-tertiary text-white border-tertiary/30' : 'border-secondary/20 text-secondary hover:text-primary hover:border-primary/20'; ?>"
            ><?php echo s($label); ?></button>
        <?php endforeach; ?>
    </div>

    <?php if ($currentSection === 'resumen'): ?>
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
        <article class="bg-surface rounded-lg border border-secondary/10 p-4"><p class="label-mono text-[10px] text-secondary mb-1">Staff activo</p><p class="text-2xl font-display font-bold text-primary"><?php echo (int) $dailyKpis['staff_active']; ?></p></article>
        <article class="bg-surface rounded-lg border border-secondary/10 p-4"><p class="label-mono text-[10px] text-secondary mb-1">Trabajando ahora</p><p class="text-2xl font-display font-bold text-emerald-700"><?php echo (int) $dailyKpis['clocked_in']; ?></p></article>
        <article class="bg-surface rounded-lg border border-secondary/10 p-4"><p class="label-mono text-[10px] text-secondary mb-1">Turnos hoy</p><p class="text-2xl font-display font-bold text-blue-700"><?php echo (int) $dailyKpis['planned_today']; ?></p></article>
        <article class="bg-surface rounded-lg border border-secondary/10 p-4"><p class="label-mono text-[10px] text-secondary mb-1">Sin salida</p><p class="text-2xl font-display font-bold text-amber-700"><?php echo (int) $dailyKpis['missing_clock_out']; ?></p></article>
    </div>

    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
        <article class="bg-surface rounded-lg border border-secondary/10 p-4"><p class="label-mono text-[10px] text-secondary mb-1">Empleados RRHH</p><p class="text-2xl font-display font-bold text-primary"><?php echo (int) $firstUseSummary['staff_total']; ?></p></article>
        <article class="bg-surface rounded-lg border border-secondary/10 p-4"><p class="label-mono text-[10px] text-secondary mb-1">Solicitudes pendientes</p><p class="text-2xl font-display font-bold <?php echo count($pendingAbsences) > 0 ? 'text-amber-700' : 'text-primary'; ?>"><?php echo (int) count($pendingAbsences); ?></p></article>
        <article class="bg-surface rounded-lg border border-secondary/10 p-4"><p class="label-mono text-[10px] text-secondary mb-1">Días sin cierre</p><p class="text-2xl font-display font-bold <?php echo count($pendingCloseDays) > 0 ? 'text-amber-700' : 'text-primary'; ?>"><?php echo (int) count($pendingCloseDays); ?></p></article>
        <article class="bg-surface rounded-lg border border-secondary/10 p-4"><p class="label-mono text-[10px] text-secondary mb-1">Eventos auditoría</p><p class="text-2xl font-display font-bold text-tertiary"><?php echo (int) $auditPagination['total']; ?></p></article>
    </div>

    <?php
        $jsonFlags = JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP;
        $chartLabels = array_map(static fn (string $d): string => date('d/m', strtotime($d)), array_keys($workedPlannedDaily));
        $chartPlannedH = array_map(static fn (array $v): float => round(((int) $v['planned']) / 60, 1), array_values($workedPlannedDaily));
        $chartWorkedH = array_map(static fn (array $v): float => round(((int) $v['worked']) / 60, 1), array_values($workedPlannedDaily));
        $chartAuditCounts = array_values($auditDaily);
        $occupancyPct = (int) $dailyKpis['staff_active'] > 0
            ? (int) round(((int) $dailyKpis['clocked_in'] / (int) $dailyKpis['staff_active']) * 100)
            : 0;
        $chartConfigs = [
            'occupancy' => [
                'type' => 'radialBar',
                'height' => 260,
                'series' => [$occupancyPct],
                'labels' => ['Ocupación'],
                'colors' => ['#059669'],
            ],
            'absences' => [
                'type' => 'donut',
                'height' => 260,
                'title' => 'Ausencias',
                'series' => [(int) $absenceStatusCounts['pending'], (int) $absenceStatusCounts['approved'], (int) $absenceStatusCounts['rejected']],
                'labels' => ['Pendientes', 'Aprobadas', 'Rechazadas'],
                'colors' => ['#f59e0b', '#059669', '#ef4444'],
            ],
            'schedules' => [
                'type' => 'donut',
                'height' => 260,
                'title' => 'Plantillas de horario',
                'series' => [(int) $scheduleActiveCounts['active'], (int) $scheduleActiveCounts['inactive']],
                'labels' => ['Activas', 'Inactivas'],
                'colors' => ['#a855f7', '#94a3b8'],
            ],
            'hours' => [
                'type' => 'line',
                'height' => 280,
                'categories' => $chartLabels,
                'colors' => ['#6366f1', '#059669'],
                'series' => [
                    ['name' => 'Planificado (h)', 'data' => $chartPlannedH, 'smooth' => true, 'areaStyle' => ['opacity' => 0.2]],
                    ['name' => 'Trabajado (h)', 'data' => $chartWorkedH, 'smooth' => true, 'areaStyle' => ['opacity' => 0.2]],
                ],
            ],
            'audit' => [
                'type' => 'line',
                'height' => 280,
                'categories' => $chartLabels,
                'colors' => ['#ec4899'],
                'series' => [
                    ['name' => 'Eventos', 'data' => $chartAuditCounts, 'smooth' => true, 'areaStyle' => ['opacity' => 0.25]],
                ],
            ],
        ];
    ?>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
        <div class="bg-surface rounded-lg border border-secondary/10 shadow-xs p-6">
            <p class="label-mono text-secondary mb-3">Ocupación de staff ahora</p>
            <div id="fichador-chart-ocupacion" data-crm-chart="echarts" data-chart-config='<?php echo json_encode($chartConfigs['occupancy'], $jsonFlags); ?>'></div>
        </div>
        <div class="bg-surface rounded-lg border border-secondary/10 shadow-xs p-6">
            <p class="label-mono text-secondary mb-3">Ausencias por estado</p>
            <div id="fichador-chart-ausencias" data-crm-chart="echarts" data-chart-config='<?php echo json_encode($chartConfigs['absences'], $jsonFlags); ?>'></div>
        </div>
        <div class="bg-surface rounded-lg border border-secondary/10 shadow-xs p-6">
            <p class="label-mono text-secondary mb-3">Plantillas de horario: activas vs inactivas</p>
            <div id="fichador-chart-horarios" data-crm-chart="echarts" data-chart-config='<?php echo json_encode($chartConfigs['schedules'], $jsonFlags); ?>'></div>
        </div>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
        <div class="bg-surface rounded-lg border border-secondary/10 shadow-xs p-6">
            <p class="label-mono text-secondary mb-3">Horas planificadas vs trabajadas (últimos 14 días)</p>
            <div id="fichador-chart-horas" data-crm-chart="echarts" data-chart-config='<?php echo json_encode($chartConfigs['hours'], $jsonFlags); ?>'></div>
        </div>
        <div class="bg-surface rounded-lg border border-secondary/10 shadow-xs p-6">
            <p class="label-mono text-secondary mb-3">Eventos de auditoría (últimos 14 días)</p>
            <div id="fichador-chart-auditoria" data-crm-chart="echarts" data-chart-config='<?php echo json_encode($chartConfigs['audit'], $jsonFlags); ?>'></div>
        </div>
    </div>

    <div class="bg-surface rounded-lg border border-secondary/10 shadow-xs p-6">
        <p class="label-mono text-secondary mb-3">Primer uso PYME (España)</p>
        <div class="grid grid-cols-1 md:grid-cols-4 gap-3 mb-4">
            <article class="bg-neutral/40 border border-secondary/10 rounded-md p-3"><p class="label-mono text-[9px] text-secondary mb-1">Plantillas horario</p><p class="text-lg font-display font-bold text-primary"><?php echo (int) $firstUseSummary['schedules']; ?></p></article>
            <article class="bg-neutral/40 border border-secondary/10 rounded-md p-3"><p class="label-mono text-[9px] text-secondary mb-1">Empleados RRHH</p><p class="text-lg font-display font-bold text-primary"><?php echo (int) $firstUseSummary['staff_total']; ?></p></article>
            <article class="bg-neutral/40 border border-secondary/10 rounded-md p-3"><p class="label-mono text-[9px] text-secondary mb-1">Con horario asignado</p><p class="text-lg font-display font-bold text-primary"><?php echo (int) $firstUseSummary['staff_with_schedule']; ?></p></article>
            <article class="bg-neutral/40 border border-secondary/10 rounded-md p-3"><p class="label-mono text-[9px] text-secondary mb-1">Turnos desde hoy</p><p class="text-lg font-display font-bold text-primary"><?php echo (int) $firstUseSummary['shifts_future']; ?></p></article>
        </div>
    </div>

    <?php endif; ?>

    <?php if ($currentSection === 'cumplimiento'): ?>
    <div class="bg-surface rounded-lg border border-secondary/10 shadow-xs p-6 space-y-3">
        <p class="label-mono text-secondary">Verificación de integridad</p>
        <p class="label-mono text-[10px] <?php echo (int) $firstUseSummary['entries_chain_issues'] === 0 ? 'text-emerald-700' : 'text-red-700'; ?>">
            <?php echo (int) $firstUseSummary['entries_chain_issues'] === 0 ? 'Cadena hash consistente (sin incidencias).' : ('Cadena hash con incidencias: ' . (int) $firstUseSummary['entries_chain_issues']); ?>
        </p>
        <?php if (!empty($chainIssues)): ?>
            <div class="max-h-[180px] overflow-auto border border-secondary/10 rounded-md">
                <table class="w-full text-left border-collapse min-w-[540px]">
                    <thead><tr class="bg-neutral/30 border-b border-secondary/10"><th class="px-3 py-2 label-mono text-secondary">ID</th><th class="px-3 py-2 label-mono text-secondary">Fecha</th><th class="px-3 py-2 label-mono text-secondary">Tipo</th></tr></thead>
                    <tbody class="divide-y divide-secondary/10">
                    <?php foreach ($chainIssues as $ci): ?>
                        <tr>
                            <td class="px-3 py-2 label-mono text-[10px] text-primary"><?php echo (int) ($ci['id'] ?? 0); ?></td>
                            <td class="px-3 py-2 label-mono text-[10px] text-secondary"><?php echo s((string) ($ci['clocked_at'] ?? '')); ?></td>
                            <td class="px-3 py-2 label-mono text-[10px] text-secondary"><?php echo s((string) ($ci['clock_type'] ?? '')); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if ($currentSection === 'auditoria'): ?>
    <div class="bg-surface rounded-lg border border-secondary/10 shadow-xs overflow-hidden">
        <div class="px-6 py-4 border-b border-secondary/10 bg-neutral/20">
            <p class="label-mono text-[10px] text-secondary">Trazabilidad de cambios (auditoría)</p>
        </div>
        <div class="px-6 py-4 border-b border-secondary/10 bg-neutral/10">
            <form hx-get="router.php?view=fichador_admin&section=auditoria" hx-target="#main-content" hx-swap="innerHTML" class="grid grid-cols-1 md:grid-cols-5 gap-3 items-end">
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Desde</label>
                    <input type="text" name="audit_from" value="<?php echo s((string) $auditFilters['from']); ?>" data-core-datepicker data-core-datepicker-placeholder="Desde" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="<?php echo s(ui_field_classes('text')); ?>">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Hasta</label>
                    <input type="text" name="audit_to" value="<?php echo s((string) $auditFilters['to']); ?>" data-core-datepicker data-core-datepicker-placeholder="Hasta" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Actor</label>
                    <select name="audit_actor_id" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                        <option value="0">Todos</option>
                        <?php foreach ($auditActorOptions as $opt): ?>
                            <?php $optId = (int) ($opt['performed_by'] ?? 0); ?>
                            <option value="<?php echo $optId; ?>" <?php echo $auditFilters['actor_id'] === $optId ? 'selected' : ''; ?>>
                                <?php echo s((string) (($opt['name'] ?? '') !== '' ? $opt['name'] : ('Usuario #' . $optId))); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Entidad</label>
                    <select name="audit_entity" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                        <option value="">Todas</option>
                        <?php foreach ($auditEntityOptions as $etype): ?>
                            <option value="<?php echo s((string) $etype); ?>" <?php echo $auditFilters['entity'] === (string) $etype ? 'selected' : ''; ?>>
                                <?php echo s((string) $etype); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="flex gap-2 justify-end">
                    <input type="hidden" name="audit_per_page" value="<?php echo (int) $auditPagination['per_page']; ?>">
                    <button type="submit" class="px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase tracking-tight">Filtrar</button>
                    <button type="button" hx-get="router.php?view=fichador_admin&section=auditoria" hx-target="#main-content" hx-swap="innerHTML" class="px-4 py-2 rounded-md border border-secondary/20 text-secondary font-display font-bold text-sm uppercase tracking-tight hover:text-primary">Limpiar</button>
                </div>
            </form>
        </div>
        <div class="overflow-x-auto max-h-[260px]">
            <table class="w-full text-left border-collapse min-w-[980px]">
                <thead><tr class="bg-neutral/30 border-b border-secondary/10"><th class="px-4 py-3 label-mono text-secondary">Fecha</th><th class="px-4 py-3 label-mono text-secondary">Actor</th><th class="px-4 py-3 label-mono text-secondary">Entidad</th><th class="px-4 py-3 label-mono text-secondary">Acción</th><th class="px-4 py-3 label-mono text-secondary">Motivo</th></tr></thead>
                <tbody class="divide-y divide-secondary/10">
                <?php if (empty($auditRows)): ?>
                    <tr><td colspan="5" class="px-4 py-8 text-center label-mono text-[10px] text-secondary">Sin eventos de auditoría todavía.</td></tr>
                <?php else: foreach ($auditRows as $ar): ?>
                    <tr>
                        <td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo s((string) ($ar['performed_at'] ?? '')); ?></td>
                        <td class="px-4 py-3 text-sm text-primary"><?php echo s((string) (($ar['performed_by_name'] ?? '') !== '' ? $ar['performed_by_name'] : 'Sistema')); ?></td>
                        <td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo s((string) ($ar['entity_type'] ?? '')); ?><?php echo (($ar['entity_id'] ?? '') !== '' ? (' #' . s((string) $ar['entity_id'])) : ''); ?></td>
                        <td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo s((string) ($ar['action'] ?? '')); ?></td>
                        <td class="px-4 py-3 text-sm text-secondary"><?php echo s((string) ($ar['reason'] ?? '')); ?></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
        <div class="px-6 py-3 border-t border-secondary/10 bg-neutral/10 flex items-center justify-between gap-3">
            <p class="label-mono text-[10px] text-secondary">
                Total: <?php echo (int) $auditPagination['total']; ?> · Página <?php echo (int) $auditPagination['page']; ?> / <?php echo (int) $auditPagination['pages']; ?>
            </p>
            <div class="flex items-center gap-2">
                <form hx-get="router.php?view=fichador_admin&section=auditoria" hx-target="#main-content" hx-swap="innerHTML" class="flex items-center gap-2 mr-2">
                    <input type="hidden" name="audit_from" value="<?php echo s((string) $auditFilters['from']); ?>">
                    <input type="hidden" name="audit_to" value="<?php echo s((string) $auditFilters['to']); ?>">
                    <input type="hidden" name="audit_actor_id" value="<?php echo (int) $auditFilters['actor_id']; ?>">
                    <input type="hidden" name="audit_entity" value="<?php echo s((string) $auditFilters['entity']); ?>">
                    <input type="hidden" name="audit_page" value="1">
                    <label class="label-mono text-[9px] text-secondary">Por página</label>
                    <select name="audit_per_page" onchange="this.form.requestSubmit()" class="bg-neutral px-2 py-1.5 rounded-xs text-[11px] border border-secondary/20 focus:border-tertiary outline-hidden">
                        <option value="25" <?php echo (int) $auditPagination['per_page'] === 25 ? 'selected' : ''; ?>>25</option>
                        <option value="50" <?php echo (int) $auditPagination['per_page'] === 50 ? 'selected' : ''; ?>>50</option>
                        <option value="100" <?php echo (int) $auditPagination['per_page'] === 100 ? 'selected' : ''; ?>>100</option>
                    </select>
                </form>
                <?php
                    $qPrev = http_build_query([
                        'view' => 'fichador_admin',
                        'audit_from' => (string) $auditFilters['from'],
                        'audit_to' => (string) $auditFilters['to'],
                        'audit_actor_id' => (int) $auditFilters['actor_id'],
                        'audit_entity' => (string) $auditFilters['entity'],
                        'audit_per_page' => (int) $auditPagination['per_page'],
                        'audit_page' => max(1, (int) $auditPagination['page'] - 1),
                    ]);
                    $qNext = http_build_query([
                        'view' => 'fichador_admin',
                        'audit_from' => (string) $auditFilters['from'],
                        'audit_to' => (string) $auditFilters['to'],
                        'audit_actor_id' => (int) $auditFilters['actor_id'],
                        'audit_entity' => (string) $auditFilters['entity'],
                        'audit_per_page' => (int) $auditPagination['per_page'],
                        'audit_page' => min((int) $auditPagination['pages'], (int) $auditPagination['page'] + 1),
                    ]);
                ?>
                <button type="button" <?php echo (int) $auditPagination['page'] <= 1 ? 'disabled' : ''; ?>
                        hx-get="router.php?<?php echo s($qPrev); ?>" hx-target="#main-content" hx-swap="innerHTML"
                        class="px-3 py-1.5 rounded-xs label-mono text-[9px] border <?php echo (int) $auditPagination['page'] <= 1 ? 'bg-neutral text-secondary border-secondary/20 cursor-not-allowed' : 'border-secondary/20 text-secondary hover:text-primary hover:border-primary/20'; ?>">
                    Anterior
                </button>
                <button type="button" <?php echo (int) $auditPagination['page'] >= (int) $auditPagination['pages'] ? 'disabled' : ''; ?>
                        hx-get="router.php?<?php echo s($qNext); ?>" hx-target="#main-content" hx-swap="innerHTML"
                        class="px-3 py-1.5 rounded-xs label-mono text-[9px] border <?php echo (int) $auditPagination['page'] >= (int) $auditPagination['pages'] ? 'bg-neutral text-secondary border-secondary/20 cursor-not-allowed' : 'border-secondary/20 text-secondary hover:text-primary hover:border-primary/20'; ?>">
                    Siguiente
                </button>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($currentSection === 'cumplimiento'): ?>
    <div class="bg-surface rounded-lg border border-secondary/10 shadow-xs p-6 space-y-3">
        <h2 class="font-display font-bold text-primary">Kiosco público y PIN</h2>
        <p class="text-sm text-secondary">Abre la URL pública del kiosco en cualquier tablet. Cada empleado ficha con su código y PIN personal. El canal se activa o desactiva en la configuración de abajo.</p>
        <?php if ($kioskPublicActive && $kioskPublicAlias !== ''): ?>
            <a href="<?php echo s(function_exists('app_path') ? app_path('router.php?public_alias=' . rawurlencode($kioskPublicAlias)) : '/router.php?public_alias=' . rawurlencode($kioskPublicAlias)); ?>" target="_blank" rel="noopener" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Abrir kiosco público</a>
        <?php else: ?>
            <p class="text-sm text-secondary">El alias público «<?php echo s($kioskPublicAlias); ?>» aún no está publicado. Ejecuta la sincronización del core.</p>
        <?php endif; ?>
        <?php if (isset($kioskResult['pin'])): ?>
            <p role="status" class="p-3 rounded-md bg-neutral text-primary">Entrega de forma privada el PIN personal para <?php echo s((string) ($kioskResult['employee_code'] ?? '')); ?>: <strong><?php echo s((string) $kioskResult['pin']); ?></strong>. Esta pantalla no volverá a mostrarlo; rota el PIN si se pierde.</p>
        <?php endif; ?>
        <form hx-post="router.php?view=fichador_admin&action=manage_kiosk&section=cumplimiento" hx-target="#main-content" hx-swap="innerHTML" class="flex flex-wrap items-end gap-2">
            <label class="text-xs text-secondary">Empleado
                <select name="user_id" required class="<?php echo s(ui_field_classes('select')); ?>">
                    <option value="">Seleccionar</option>
                    <?php foreach ($staffRows as $staff): ?>
                        <option value="<?php echo (int) $staff['user_id']; ?>"><?php echo s((string) ($staff['employee_code'] ?? '')); ?> · <?php echo s((string) ($staff['user_name'] ?? '')); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button type="submit" name="op" value="rotate_pin" class="<?php echo s(ui_button_classes('primary')); ?>">Generar PIN</button>
            <button type="submit" name="op" value="revoke_pin" class="<?php echo s(ui_button_classes('danger')); ?>">Revocar PIN</button>
        </form>
    </div>
    <div class="bg-surface rounded-lg border border-secondary/10 shadow-xs p-6">
        <p class="label-mono text-secondary mb-3">Configuración de jornada</p>
        <form hx-post="router.php?view=fichador_admin&action=save_settings&section=cumplimiento" hx-target="#main-content" hx-swap="innerHTML" class="grid grid-cols-1 md:grid-cols-4 gap-3 items-end">
            <label class="flex items-center gap-2 md:col-span-2 bg-neutral px-3 py-2 rounded-md border border-secondary/20">
                <input type="checkbox" name="crm_clock_enabled" value="1" <?php echo (int) $settings['crm_clock_enabled'] === 1 ? 'checked' : ''; ?> class="ui-field">
                <span class="label-mono text-[10px] text-primary">Permitir fichar en CRM web y app móvil</span>
            </label>
            <label class="flex items-center gap-2 md:col-span-2 bg-neutral px-3 py-2 rounded-md border border-secondary/20">
                <input type="checkbox" name="kiosk_clock_enabled" value="1" <?php echo (int) $settings['kiosk_clock_enabled'] === 1 ? 'checked' : ''; ?> class="ui-field">
                <span class="label-mono text-[10px] text-primary">Permitir fichar desde kiosco autorizado</span>
            </label>
            <label class="flex items-center gap-2 md:col-span-1 bg-neutral px-3 py-2 rounded-md border border-secondary/20">
                <input type="checkbox" name="geolocation_required" value="1" <?php echo (int) $settings['geolocation_required'] === 1 ? 'checked' : ''; ?> class="rounded border-secondary/30 text-tertiary focus:ring-tertiary/40">
                <span class="label-mono text-[10px] text-primary">Geolocalización obligatoria</span>
            </label>
            <label class="flex items-center gap-2 md:col-span-1 bg-neutral px-3 py-2 rounded-md border border-secondary/20">
                <input type="checkbox" name="auto_close_enabled" value="1" <?php echo (int) $settings['auto_close_enabled'] === 1 ? 'checked' : ''; ?> class="rounded border-secondary/30 text-tertiary focus:ring-tertiary/40">
                <span class="label-mono text-[10px] text-primary">Autocierre diario activo</span>
            </label>
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-1">Inicio jornada</label>
                <input type="text" name="workday_start" value="<?php echo s((string) $settings['workday_start']); ?>" data-core-datepicker data-core-datepicker-enable-time="true" data-core-datepicker-no-calendar="true" data-core-datepicker-alt-format="H:i" data-core-datepicker-value-format="H:i" data-core-datepicker-placeholder="Inicio jornada" class="<?php echo s(ui_field_classes('text')); ?>">
            </div>
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-1">Fin jornada</label>
                <input type="text" name="workday_end" value="<?php echo s((string) $settings['workday_end']); ?>" data-core-datepicker data-core-datepicker-enable-time="true" data-core-datepicker-no-calendar="true" data-core-datepicker-alt-format="H:i" data-core-datepicker-value-format="H:i" data-core-datepicker-placeholder="Fin jornada" class="<?php echo s(ui_field_classes('text')); ?>">
            </div>
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-1">Tolerancia (min)</label>
                <input type="number" name="tolerance_minutes" min="0" max="240" value="<?php echo (int) $settings['tolerance_minutes']; ?>" class="<?php echo s(ui_field_classes('number')); ?>">
            </div>
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-1">Precisión máxima (m)</label>
                <input type="number" name="max_accuracy_meters" min="5" max="5000" value="<?php echo (int) $settings['max_accuracy_meters']; ?>" class="<?php echo s(ui_field_classes('number')); ?>">
            </div>
            <label class="flex items-center gap-2 md:col-span-1 bg-neutral px-3 py-2 rounded-md border border-secondary/20">
                <input type="checkbox" name="geofence_enabled" value="1" <?php echo (int) $settings['geofence_enabled'] === 1 ? 'checked' : ''; ?> class="rounded border-secondary/30 text-tertiary focus:ring-tertiary/40">
                <span class="label-mono text-[10px] text-primary">Geocerca de oficina</span>
            </label>
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-1">Latitud oficina</label>
                <input type="text" name="geofence_center_lat" value="<?php echo s((string) $settings['geofence_center_lat']); ?>" placeholder="37.3890924" class="<?php echo s(ui_field_classes('text')); ?>">
            </div>
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-1">Longitud oficina</label>
                <input type="text" name="geofence_center_lng" value="<?php echo s((string) $settings['geofence_center_lng']); ?>" placeholder="-5.9844589" class="<?php echo s(ui_field_classes('text')); ?>">
            </div>
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-1">Radio geocerca (m)</label>
                <input type="number" name="geofence_radius_meters" min="10" max="20000" value="<?php echo (int) $settings['geofence_radius_meters']; ?>" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
            </div>
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-1">Hora autocierre</label>
                <input type="text" name="auto_close_time" value="<?php echo s((string) $settings['auto_close_time']); ?>" data-core-datepicker data-core-datepicker-enable-time="true" data-core-datepicker-no-calendar="true" data-core-datepicker-alt-format="H:i" data-core-datepicker-value-format="H:i" data-core-datepicker-placeholder="Auto cierre" class="<?php echo s(ui_field_classes('text')); ?>">
            </div>
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-1">Días atrás autocierre</label>
                <input type="number" name="auto_close_days_back" min="1" max="14" value="<?php echo (int) $settings['auto_close_days_back']; ?>" class="<?php echo s(ui_field_classes('number')); ?>">
            </div>
            <div class="md:col-span-2">
                <p class="label-mono text-[9px] text-secondary">Última ejecución automática: <?php echo s((string) ($settings['last_auto_close_date'] ?: 'nunca')); ?></p>
            </div>
            <div class="md:col-span-4 flex justify-end">
                <button type="submit" class="px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase tracking-tight">Guardar ajustes</button>
            </div>
        </form>
    </div>
    <?php endif; ?>

    <?php if ($currentSection === 'rrhh'): ?>
        <div class="bg-surface rounded-lg border border-secondary/10 shadow-xs overflow-hidden">
            <button type="button" class="fichador-accordion-toggle w-full flex items-center justify-between px-6 py-4 bg-neutral/20 hover:bg-neutral/30 transition-colors" data-target="fichador-acc-empleado">
                <p class="label-mono text-secondary">Alta empleados</p>
                <span class="fichador-accordion-chevron label-mono text-[9px] text-secondary transition-transform">&#9662;</span>
            </button>
            <div id="fichador-acc-empleado" class="p-6 space-y-3">
            <form id="fichador-employee-form" hx-post="router.php?view=fichador_admin&action=manage_staff&section=rrhh&open=empleados_lista" hx-target="#main-content" hx-swap="innerHTML" class="grid grid-cols-1 md:grid-cols-4 gap-3">
                <input type="hidden" name="op" value="save_employee">
                <div class="md:col-span-4">
                    <label class="label-mono text-[10px] text-secondary block mb-1">Usuario</label>
                    <select name="user_id" required class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                        <option value="">Seleccionar usuario...</option>
                        <?php foreach ($usersOptions as $u): ?>
                            <option value="<?php echo (int) ($u['id'] ?? 0); ?>"
                                    data-name="<?php echo s((string) ($u['name'] ?? '')); ?>"
                                    data-email="<?php echo s((string) ($u['prefill_contact_email'] ?? '')); ?>"
                                    data-legal-first-name="<?php echo s((string) ($u['prefill_legal_first_name'] ?? '')); ?>"
                                    data-legal-surnames="<?php echo s((string) ($u['prefill_legal_surnames'] ?? '')); ?>"
                                    data-legal-document-type="<?php echo s((string) ($u['prefill_legal_document_type'] ?? 'dni')); ?>"
                                    data-legal-document-number="<?php echo s((string) ($u['prefill_legal_document_number'] ?? '')); ?>"
                                    data-address-line1="<?php echo s((string) ($u['prefill_address_line1'] ?? '')); ?>"
                                    data-address-country-code="<?php echo s((string) ($u['prefill_address_country_code'] ?? 'ES')); ?>">
                                <?php echo s((string) ($u['name'] ?? 'Usuario')); ?><?php echo !empty($u['email']) ? ' · ' . s((string) $u['email']) : ''; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <input type="text" name="employee_code" placeholder="Código empleado" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                <input type="text" name="team_name" placeholder="Equipo (ej: Ventas)" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                <input type="text" name="contract_type" placeholder="Contrato (ej: indefinido)" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                <label class="flex items-center gap-2 text-sm text-secondary"><input type="checkbox" name="is_part_time" value="1" class="ui-field"> Contrato a tiempo parcial</label>
                <select name="employment_status" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                    <option value="active">Activo</option>
                    <option value="inactive">Inactivo</option>
                    <option value="leave">Baja/permiso</option>
                </select>
                <div class="md:col-span-4 rounded-md border border-amber-500/30 bg-amber-500/5 p-3">
                    <p class="label-mono text-[10px] text-amber-800 mb-2">Identidad legal obligatoria e inmutable tras el alta (salvo NIE → DNI auditado).</p>
                    <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
                        <input type="text" name="legal_first_name" required placeholder="Nombre legal" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                        <input type="text" name="legal_surnames" required placeholder="Apellidos legales" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                        <select name="legal_document_type" required class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden"><option value="dni">DNI</option><option value="nie">NIE</option></select>
                        <input type="text" name="legal_document_number" required placeholder="DNI/NIE" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                    </div>
                </div>
                <input type="email" name="contact_email" required placeholder="Correo de contacto" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                <input type="text" name="address_line1" required placeholder="Dirección física" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                <input type="text" name="address_postal_code" required placeholder="Código postal" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                <input type="text" name="address_locality" required placeholder="Localidad" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                <input type="text" name="address_country_code" required value="ES" maxlength="2" placeholder="País (ES)" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                <select name="schedule_id" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                    <option value="0">Sin horario</option>
                    <?php foreach ($scheduleRows as $sc): ?>
                        <option value="<?php echo (int) ($sc['id'] ?? 0); ?>"><?php echo s((string) ($sc['name'] ?? 'Horario')); ?></option>
                    <?php endforeach; ?>
                </select>
                <input type="number" step="0.25" min="0" max="80" name="weekly_hours" value="40" placeholder="Horas semanales" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                <input type="text" name="start_date" data-core-datepicker data-core-datepicker-placeholder="Fecha de alta" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                <input type="text" name="end_date" data-core-datepicker data-core-datepicker-placeholder="Fecha de baja (opcional)" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="md:col-span-3 bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                <div class="md:col-span-4">
                    <textarea name="notes" rows="2" placeholder="Notas internas RRHH..." class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden resize-none"></textarea>
                </div>
                <div class="md:col-span-4 flex justify-end">
                    <button type="submit" class="px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase tracking-tight">Guardar empleado</button>
                </div>
            </form>
            </div>
        </div>

    <div class="bg-surface rounded-lg border border-secondary/10 shadow-xs overflow-hidden">
        <button type="button" class="fichador-accordion-toggle w-full flex items-center justify-between px-6 py-4 bg-neutral/20 hover:bg-neutral/30 transition-colors" data-target="fichador-acc-empleados-lista">
            <p class="label-mono text-[10px] text-secondary">Empleados registrados</p>
            <span class="fichador-accordion-chevron label-mono text-[9px] text-secondary transition-transform">&#9662;</span>
        </button>
        <div id="fichador-acc-empleados-lista" class="<?php echo $isAccordionOpen('empleados_lista') ? '' : 'hidden'; ?> overflow-x-auto">
            <table class="w-full text-left border-collapse min-w-[980px]">
                <thead><tr class="bg-neutral/30 border-b border-secondary/10"><th class="px-4 py-3 label-mono text-secondary">Empleado</th><th class="px-4 py-3 label-mono text-secondary">Equipo</th><th class="px-4 py-3 label-mono text-secondary">Horario</th><th class="px-4 py-3 label-mono text-secondary">Horas</th><th class="px-4 py-3 label-mono text-secondary">Estado</th><th class="px-4 py-3 label-mono text-secondary text-right">Editar</th></tr></thead>
                <tbody class="divide-y divide-secondary/10">
                <?php if (empty($staffRows)): ?>
                    <tr><td colspan="6" class="px-4 py-8 text-center label-mono text-[10px] text-secondary">Sin empleados RRHH todavía.</td></tr>
                <?php else: foreach ($staffRows as $srow): ?>
                    <tr>
                        <td class="px-4 py-3"><p class="text-sm font-semibold text-primary"><?php echo s((string) ($srow['user_name'] ?? ('Usuario #' . (int) ($srow['user_id'] ?? 0)))); ?></p><p class="label-mono text-[9px] text-secondary"><?php echo s((string) ($srow['employee_code'] ?? '')); ?></p></td>
                        <td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo s((string) ($srow['team_name'] ?? '')); ?></td>
                        <td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo s((string) ($srow['schedule_name'] ?? 'Sin horario')); ?></td>
                        <td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo number_format((float) ($srow['weekly_hours'] ?? 0), 2, ',', '.'); ?> h</td>
                        <td class="px-4 py-3"><span class="inline-flex px-2 py-1 rounded-xs label-mono text-[9px] <?php echo (string) ($srow['employment_status'] ?? 'active') === 'active' ? 'bg-emerald-500/10 text-emerald-700' : 'bg-neutral/40 text-secondary'; ?>"><?php echo s((string) ($srow['employment_status'] ?? 'active')); ?></span></td>
                        <td class="px-4 py-3 text-right">
                            <button type="button"
                                    class="fichador-edit-employee px-2 py-1 rounded-xs label-mono text-[9px] border border-secondary/20 text-secondary hover:text-primary hover:border-primary/20"
                                    data-user-id="<?php echo (int) ($srow['user_id'] ?? 0); ?>"
                                    data-code="<?php echo s((string) ($srow['employee_code'] ?? '')); ?>"
                                    data-team="<?php echo s((string) ($srow['team_name'] ?? '')); ?>"
                                    data-contract="<?php echo s((string) ($srow['contract_type'] ?? '')); ?>"
                                    data-is-part-time="<?php echo (int) ($srow['is_part_time'] ?? 0); ?>"
                                    data-status="<?php echo s((string) ($srow['employment_status'] ?? 'active')); ?>"
                                    data-legal-first-name="<?php echo s((string) ($srow['legal_first_name'] ?? '')); ?>"
                                    data-legal-surnames="<?php echo s((string) ($srow['legal_surnames'] ?? '')); ?>"
                                    data-legal-document-type="<?php echo s((string) ($srow['legal_document_type'] ?? 'dni')); ?>"
                                    data-legal-document-number="<?php echo s((string) ($srow['legal_document_number'] ?? '')); ?>"
                                    data-contact-email="<?php echo s((string) ($srow['contact_email'] ?? '')); ?>"
                                    data-address-line1="<?php echo s((string) ($srow['address_line1'] ?? '')); ?>"
                                    data-address-postal-code="<?php echo s((string) ($srow['address_postal_code'] ?? '')); ?>"
                                    data-address-locality="<?php echo s((string) ($srow['address_locality'] ?? '')); ?>"
                                    data-address-country-code="<?php echo s((string) ($srow['address_country_code'] ?? 'ES')); ?>"
                                    data-schedule-id="<?php echo (int) ($srow['schedule_id'] ?? 0); ?>"
                                    data-weekly-hours="<?php echo s((string) ($srow['weekly_hours'] ?? '40')); ?>"
                                    data-start-date="<?php echo s((string) ($srow['start_date'] ?? '')); ?>"
                                    data-end-date="<?php echo s((string) ($srow['end_date'] ?? '')); ?>"
                                    data-notes="<?php echo s((string) ($srow['notes'] ?? '')); ?>">Editar</button>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="bg-surface rounded-lg border border-secondary/10 shadow-xs overflow-hidden">
        <button type="button" class="fichador-accordion-toggle w-full flex items-center justify-between px-6 py-4 bg-neutral/20 hover:bg-neutral/30 transition-colors" data-target="fichador-acc-horario">
            <p class="label-mono text-secondary">Plantillas de horario</p>
            <span class="fichador-accordion-chevron label-mono text-[9px] text-secondary transition-transform">&#9662;</span>
        </button>
        <div id="fichador-acc-horario" class="<?php echo $isAccordionOpen('horario') ? '' : 'hidden'; ?> p-6 space-y-3">
        <form id="fichador-schedule-form" hx-post="router.php?view=fichador_admin&action=manage_staff&section=rrhh&open=horario" hx-target="#main-content" hx-swap="innerHTML" class="grid grid-cols-1 md:grid-cols-6 gap-3">
            <input type="hidden" name="op" value="save_schedule">
            <input type="hidden" name="schedule_id" value="0">
            <input type="text" name="name" required placeholder="Nombre (ej: Jornada completa 40h)" class="<?php echo s(ui_field_classes('text')); ?> md:col-span-6">
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-1">Inicio</label>
                <input type="text" name="start_time" value="09:00" required data-core-datepicker data-core-datepicker-enable-time="true" data-core-datepicker-no-calendar="true" data-core-datepicker-alt-format="H:i" data-core-datepicker-value-format="H:i" data-core-datepicker-placeholder="Inicio" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
            </div>
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-1">Fin</label>
                <input type="text" name="end_time" value="18:00" required data-core-datepicker data-core-datepicker-enable-time="true" data-core-datepicker-no-calendar="true" data-core-datepicker-alt-format="H:i" data-core-datepicker-value-format="H:i" data-core-datepicker-placeholder="Fin" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
            </div>
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-1">Entrada 2 (opcional)</label>
                <input type="text" name="split_start_time" value="" data-core-datepicker data-core-datepicker-enable-time="true" data-core-datepicker-no-calendar="true" data-core-datepicker-alt-format="H:i" data-core-datepicker-value-format="H:i" data-core-datepicker-placeholder="Entrada 2" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
            </div>
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-1">Salida 2 (opcional)</label>
                <input type="text" name="split_end_time" value="" data-core-datepicker data-core-datepicker-enable-time="true" data-core-datepicker-no-calendar="true" data-core-datepicker-alt-format="H:i" data-core-datepicker-value-format="H:i" data-core-datepicker-placeholder="Salida 2" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
            </div>
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-1">Pausa min</label>
                <input type="number" name="break_minutes" min="0" max="240" value="60" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
            </div>
            <label class="flex items-center gap-2 bg-neutral px-3 py-2 rounded-md border border-secondary/20"><input type="checkbox" name="break_is_paid" value="1" class="ui-field"><span class="label-mono text-[10px] text-primary">Pausa retribuida</span></label>
            <label class="md:col-span-2 text-xs text-secondary">Tramos personalizados (uno por línea, HH:MM-HH:MM; hasta 8)<textarea name="custom_intervals" rows="3" class="<?php echo s(ui_field_classes('text')); ?>" placeholder="09:00-11:00&#10;11:30-14:00&#10;16:00-19:00"></textarea></label>
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-1">Tolerancia min</label>
                <input type="number" name="tolerance_minutes" min="0" max="240" value="10" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
            </div>
            <label class="flex items-center gap-2 bg-neutral px-3 py-2 rounded-md border border-secondary/20">
                <input type="checkbox" name="is_night_shift" value="1" class="rounded border-secondary/30 text-tertiary">
                <span class="label-mono text-[10px] text-primary">Turno nocturno</span>
            </label>
            <label class="flex items-center gap-2 bg-neutral px-3 py-2 rounded-md border border-secondary/20">
                <input type="checkbox" name="is_active" value="1" checked class="rounded border-secondary/30 text-tertiary">
                <span class="label-mono text-[10px] text-primary">Activo</span>
            </label>
            <div class="md:col-span-6 flex justify-end">
                <button type="submit" class="px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase tracking-tight">Guardar horario</button>
            </div>
        </form>
        <div class="max-h-[320px] overflow-auto border border-secondary/10 rounded-md">
            <table class="w-full text-left border-collapse min-w-[760px]">
                <thead><tr class="bg-neutral/20 border-b border-secondary/10"><th class="px-3 py-2 label-mono text-secondary">Nombre</th><th class="px-3 py-2 label-mono text-secondary">Tramo</th><th class="px-3 py-2 label-mono text-secondary">Pausa</th><th class="px-3 py-2 label-mono text-secondary">Estado</th><th class="px-3 py-2 label-mono text-secondary">Mi turno</th><th class="px-3 py-2 label-mono text-secondary text-right">Editar</th><th class="px-3 py-2 label-mono text-secondary text-right">Borrar</th></tr></thead>
                <tbody class="divide-y divide-secondary/10">
                    <?php foreach ($scheduleRows as $sc): ?>
                        <?php $scId = (int) ($sc['id'] ?? 0); ?>
                        <tr>
                            <?php $scSplitStart = (string) ($sc['split_start_time'] ?? ''); $scSplitEnd = (string) ($sc['split_end_time'] ?? ''); ?>
                            <td class="px-3 py-2 text-sm text-primary"><?php echo s((string) ($sc['name'] ?? 'Horario')); ?></td>
                            <td class="px-3 py-2 label-mono text-[10px] text-secondary"><?php echo s((string) ($sc['start_time'] ?? '')) . ' - ' . s((string) ($sc['end_time'] ?? '')); ?><?php echo ($scSplitStart !== '' && $scSplitEnd !== '') ? ' / ' . s($scSplitStart) . ' - ' . s($scSplitEnd) : ''; ?></td>
                            <td class="px-3 py-2 label-mono text-[10px] text-secondary"><?php echo (int) ($sc['break_minutes'] ?? 0); ?> min</td>
                            <td class="px-3 py-2"><span class="inline-flex px-2 py-1 rounded-xs label-mono text-[9px] <?php echo (int) ($sc['is_active'] ?? 1) === 1 ? 'bg-emerald-500/10 text-emerald-700' : 'bg-neutral/40 text-secondary'; ?>"><?php echo (int) ($sc['is_active'] ?? 1) === 1 ? 'activo' : 'inactivo'; ?></span></td>
                            <td class="px-3 py-2">
                                <form hx-post="router.php?view=fichador_admin&action=manage_staff&section=rrhh&open=horario" hx-target="#main-content" hx-swap="innerHTML" class="flex items-center gap-1">
                                    <input type="hidden" name="op" value="save_shift">
                                    <input type="hidden" name="user_id" value="<?php echo (int) $userId; ?>">
                                    <input type="hidden" name="schedule_id" value="<?php echo $scId; ?>">
                                    <input type="hidden" name="planned_start" value="<?php echo s((string) ($sc['start_time'] ?? '09:00')); ?>">
                                    <input type="hidden" name="planned_end" value="<?php echo s((string) ($sc['end_time'] ?? '18:00')); ?>">
                                    <input type="hidden" name="status" value="planned">
                                    <input type="text" name="work_date" value="<?php echo s(date('Y-m-d')); ?>" data-core-datepicker data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="w-28 bg-neutral px-2 py-1 rounded-xs text-[11px] border border-secondary/20 focus:border-tertiary outline-hidden">
                                    <button type="submit" class="px-2 py-1 rounded-xs label-mono text-[9px] border bg-tertiary/10 border-tertiary/30 text-tertiary hover:bg-tertiary/20">Usar</button>
                                </form>
                            </td>
                            <td class="px-3 py-2 text-right">
                                <button type="button"
                                        class="fichador-edit-schedule px-2 py-1 rounded-xs label-mono text-[9px] border border-secondary/20 text-secondary hover:text-primary hover:border-primary/20"
                                        data-id="<?php echo $scId; ?>"
                                        data-name="<?php echo s((string) ($sc['name'] ?? '')); ?>"
                                        data-start="<?php echo s((string) ($sc['start_time'] ?? '09:00')); ?>"
                                        data-end="<?php echo s((string) ($sc['end_time'] ?? '18:00')); ?>"
                                        data-split-start="<?php echo s($scSplitStart); ?>"
                                        data-split-end="<?php echo s($scSplitEnd); ?>"
                                        data-break="<?php echo (int) ($sc['break_minutes'] ?? 0); ?>"
                                        data-break-is-paid="<?php echo (int) ($sc['break_is_paid'] ?? 0); ?>"
                                        data-custom-intervals="<?php echo s(implode("\n", array_map(static fn (array $pair): string => implode('-', $pair), json_decode((string) ($sc['intervals_json'] ?? ''), true) ?: []))); ?>"
                                        data-tolerance="<?php echo (int) ($sc['tolerance_minutes'] ?? 10); ?>"
                                        data-night="<?php echo (int) ($sc['is_night_shift'] ?? 0); ?>"
                                        data-active="<?php echo (int) ($sc['is_active'] ?? 1); ?>">Editar</button>
                            </td>
                            <td class="px-3 py-2 text-right">
                                <form hx-post="router.php?view=fichador_admin&action=manage_staff&section=rrhh&open=horario" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Borrar la plantilla «<?php echo s((string) ($sc['name'] ?? '')); ?>»? Esta acción no se puede deshacer." class="inline">
                                    <input type="hidden" name="op" value="delete_schedule">
                                    <input type="hidden" name="schedule_id" value="<?php echo $scId; ?>">
                                    <button type="submit" class="px-2 py-1 rounded-xs label-mono text-[9px] border bg-red-500/10 border-red-500/30 text-red-700 hover:bg-red-500/20">Borrar</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        </div>
    </div>

    <div class="bg-surface rounded-lg border border-secondary/10 shadow-xs overflow-hidden">
        <button type="button" class="fichador-accordion-toggle w-full flex items-center justify-between px-6 py-4 bg-neutral/20 hover:bg-neutral/30 transition-colors" data-target="fichador-acc-turnos-rapidos">
            <p class="label-mono text-secondary">Asignación rápida de turnos diarios</p>
            <span class="fichador-accordion-chevron label-mono text-[9px] text-secondary transition-transform">&#9662;</span>
        </button>
        <div id="fichador-acc-turnos-rapidos" class="<?php echo $isAccordionOpen('turnos_rapidos') ? '' : 'hidden'; ?> p-6 space-y-3">
        <form hx-post="router.php?view=fichador_admin&action=manage_staff&section=rrhh&open=turnos_rapidos" hx-target="#main-content" hx-swap="innerHTML" class="grid grid-cols-1 md:grid-cols-6 gap-3">
            <input type="hidden" name="op" value="save_shift">
            <select name="user_id" required class="md:col-span-2 bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                <option value="">Empleado...</option>
                <?php foreach ($usersOptions as $u): ?>
                    <option value="<?php echo (int) ($u['id'] ?? 0); ?>"><?php echo s((string) ($u['name'] ?? 'Usuario')); ?></option>
                <?php endforeach; ?>
            </select>
            <input type="text" name="work_date" required data-core-datepicker data-core-datepicker-placeholder="Fecha" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
            <select name="schedule_id" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                <option value="0">Horario...</option>
                <?php foreach ($scheduleRows as $sc): ?>
                    <option value="<?php echo (int) ($sc['id'] ?? 0); ?>"><?php echo s((string) ($sc['name'] ?? 'Horario')); ?></option>
                <?php endforeach; ?>
            </select>
            <input type="text" name="planned_start" data-core-datepicker data-core-datepicker-enable-time="true" data-core-datepicker-no-calendar="true" data-core-datepicker-alt-format="H:i" data-core-datepicker-value-format="H:i" data-core-datepicker-placeholder="Inicio planificado" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
            <input type="text" name="planned_end" data-core-datepicker data-core-datepicker-enable-time="true" data-core-datepicker-no-calendar="true" data-core-datepicker-alt-format="H:i" data-core-datepicker-value-format="H:i" data-core-datepicker-placeholder="Fin planificado" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
            <select name="status" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                <option value="planned">Planificado</option>
                <option value="completed">Completado</option>
                <option value="absent">Ausente</option>
                <option value="cancelled">Cancelado</option>
            </select>
            <input type="text" name="notes" placeholder="Nota turno..." class="md:col-span-4 bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
            <div class="md:col-span-1 md:col-start-6 flex justify-end">
                <button type="submit" class="px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase tracking-tight">Guardar turno</button>
            </div>
        </form>
        <div class="max-h-[220px] overflow-auto border border-secondary/10 rounded-md">
            <table class="w-full text-left border-collapse min-w-[900px]">
                <thead><tr class="bg-neutral/20 border-b border-secondary/10"><th class="px-3 py-2 label-mono text-secondary">Fecha</th><th class="px-3 py-2 label-mono text-secondary">Empleado</th><th class="px-3 py-2 label-mono text-secondary">Horario</th><th class="px-3 py-2 label-mono text-secondary">Tramo</th><th class="px-3 py-2 label-mono text-secondary">Estado</th></tr></thead>
                <tbody class="divide-y divide-secondary/10">
                <?php if (empty($shiftRows)): ?>
                    <tr><td colspan="5" class="px-3 py-8 text-center label-mono text-[10px] text-secondary">Sin turnos cargados.</td></tr>
                <?php else: foreach ($shiftRows as $sh): ?>
                    <tr>
                        <td class="px-3 py-2 label-mono text-[10px] text-secondary"><?php echo s((string) ($sh['work_date'] ?? '')); ?></td>
                        <td class="px-3 py-2 text-sm text-primary"><?php echo s((string) ($sh['user_name'] ?? 'Usuario')); ?></td>
                        <td class="px-3 py-2 label-mono text-[10px] text-secondary"><?php echo s((string) ($sh['schedule_name'] ?? 'Manual')); ?></td>
                        <td class="px-3 py-2 label-mono text-[10px] text-secondary"><?php echo s((string) ($sh['planned_start'] ?? '--:--')); ?> - <?php echo s((string) ($sh['planned_end'] ?? '--:--')); ?></td>
                        <td class="px-3 py-2"><span class="inline-flex px-2 py-1 rounded-xs label-mono text-[9px] <?php echo (string) ($sh['status'] ?? 'planned') === 'planned' ? 'bg-blue-500/10 text-blue-700' : 'bg-neutral/40 text-secondary'; ?>"><?php echo s((string) ($sh['status'] ?? 'planned')); ?></span></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($currentSection === 'cierres'): ?>
    <div class="bg-surface rounded-lg border border-secondary/10 shadow-xs p-6 space-y-3">
        <p class="label-mono text-secondary">Tiempo parcial · resumen mensual revisado</p>
        <p class="text-xs text-secondary">Cierra todas las jornadas del mes. Indica manualmente minutos ordinarios y complementarios; deben sumar el tiempo observado. La copia queda disponible al trabajador.</p>
        <form hx-post="router.php?view=fichador_admin&amp;action=monthly_review&amp;section=cierres" hx-target="#main-content" hx-swap="innerHTML" class="grid grid-cols-1 md:grid-cols-5 gap-3 items-end">
            <input type="hidden" name="op" value="review">
            <label class="text-xs">Empleado<select name="user_id" required class="<?php echo s(ui_field_classes('select')); ?>"><option value="">Selecciona</option><?php foreach ($staffRows as $srow): if ((int) ($srow['is_part_time'] ?? 0) !== 1) continue; ?><option value="<?php echo (int) $srow['user_id']; ?>"><?php echo s((string) ($srow['user_name'] ?? $srow['employee_code'] ?? '')); ?></option><?php endforeach; ?></select></label>
            <label class="text-xs">Mes cerrado<input type="month" name="work_month" required max="<?php echo s(date('Y-m', strtotime('last month'))); ?>" class="<?php echo s(ui_field_classes('text')); ?>"></label>
            <label class="text-xs">Ordinarias (min)<input type="number" name="ordinary_minutes" required min="0" class="<?php echo s(ui_field_classes('number')); ?>"></label>
            <label class="text-xs">Complementarias (min)<input type="number" name="complementary_minutes" required min="0" class="<?php echo s(ui_field_classes('number')); ?>"></label>
            <button type="submit" class="<?php echo s(ui_button_classes('primary')); ?>">Publicar copia</button>
        </form>
    </div>
    <div class="bg-surface rounded-lg border border-secondary/10 shadow-xs p-6 space-y-3">
        <p class="label-mono text-secondary">Corrección de fichaje · añade un evento, conserva el original</p>
        <form hx-post="router.php?view=fichador_admin&amp;action=correct_clock&amp;section=cierres" hx-target="#main-content" hx-swap="innerHTML" class="grid grid-cols-1 md:grid-cols-5 gap-3 items-end">
            <label class="text-xs">Empleado<select name="user_id" required class="<?php echo s(ui_field_classes('select')); ?>"><option value="">Selecciona</option><?php foreach ($staffRows as $srow): ?><option value="<?php echo (int) $srow['user_id']; ?>"><?php echo s((string) ($srow['user_name'] ?? $srow['employee_code'] ?? '')); ?></option><?php endforeach; ?></select></label>
            <label class="text-xs">Evento<select name="clock_type" required class="<?php echo s(ui_field_classes('select')); ?>"><option value="in">Entrada</option><option value="out">Salida</option><option value="break_start">Inicio pausa</option><option value="break_end">Fin pausa</option></select></label>
            <label class="text-xs">Fecha y hora efectiva (UTC)<input type="datetime-local" name="clocked_at" required step="1" class="<?php echo s(ui_field_classes('text')); ?>"></label>
            <label class="text-xs">Motivo<input type="text" name="reason" required minlength="10" maxlength="1000" class="<?php echo s(ui_field_classes('text')); ?>"></label>
            <button type="submit" class="<?php echo s(ui_button_classes('primary')); ?>">Añadir corrección</button>
        </form>
    </div>
    <div class="bg-surface rounded-lg border border-secondary/10 shadow-xs p-6 space-y-4">
        <p class="label-mono text-secondary">Cierre diario</p>
        <div class="flex flex-wrap items-end gap-6">
            <form hx-post="router.php?view=fichador_admin&action=close_day&section=cierres" hx-target="#main-content" hx-swap="innerHTML" class="flex items-end gap-2">
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Fecha de cierre</label>
                    <input type="text" name="work_date" value="<?php echo s(date('Y-m-d')); ?>" data-core-datepicker data-core-datepicker-placeholder="Fecha" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="w-40 bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                </div>
                <button type="submit" class="px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase tracking-tight whitespace-nowrap">Cerrar/Recalcular día</button>
            </form>
            <form hx-post="router.php?view=fichador_admin&action=auto_close&section=cierres" hx-target="#main-content" hx-swap="innerHTML" class="flex items-end gap-2">
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-1">Autocierre (días atrás)</label>
                    <input type="number" name="days_back" min="1" max="60" value="7" class="w-24 bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                </div>
                <button type="submit" class="px-4 py-2 rounded-md border border-secondary/20 text-secondary font-display font-bold text-sm uppercase tracking-tight hover:text-primary whitespace-nowrap">Cerrar pendientes</button>
            </form>
        </div>
        <p class="label-mono text-[9px] text-secondary">Días detectados sin cierre: <?php echo (int) count($pendingCloseDays); ?></p>
    </div>

    <div class="bg-surface rounded-lg border border-secondary/10 shadow-xs p-6 space-y-3">
        <p class="label-mono text-secondary">Exportar registro de jornada</p>
        <form method="post" action="router.php?view=fichador_admin&amp;action=export_report_admin" target="_blank" class="grid grid-cols-1 md:grid-cols-6 gap-3 items-end">
            <input type="hidden" name="scope" value="all">
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-1">Empleado</label>
                <select name="employee_id" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                    <option value="0">Todos los empleados</option>
                    <?php foreach ($staffRows as $srow): ?>
                        <option value="<?php echo (int) ($srow['user_id'] ?? 0); ?>"><?php echo s((string) ($srow['user_name'] ?? ('Usuario #' . (int) ($srow['user_id'] ?? 0)))); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-1">Desde</label>
                <input type="text" name="from" value="<?php echo s(date('Y-m-01')); ?>" data-core-datepicker data-core-datepicker-placeholder="Desde" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
            </div>
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-1">Hasta</label>
                <input type="text" name="to" value="<?php echo s(date('Y-m-d')); ?>" data-core-datepicker data-core-datepicker-placeholder="Hasta" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
            </div>
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-1">Datos</label>
                <select name="dataset" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                    <option value="entries">Fichajes (detalle)</option>
                    <option value="summary">Resumen diario cerrado</option>
                    <option value="shifts">Turnos planificados</option>
                    <option value="absences">Ausencias y permisos</option>
                    <option value="monthly">Resumen mensual parcial</option>
                </select>
            </div>
            <div class="md:col-span-2 flex justify-end">
                <button type="submit" class="px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase tracking-tight">Descargar CSV</button>
            </div>
        </form>
    </div>

    <div class="bg-surface rounded-lg border border-secondary/10 shadow-xs overflow-hidden">
        <div class="px-6 py-4 border-b border-secondary/10 bg-neutral/20 flex flex-wrap items-center gap-3">
            <p class="label-mono text-[10px] text-secondary mr-auto">Cierres diarios<?php echo $closuresUserId > 0 ? ' · filtrado por empleado' : ''; ?></p>
            <form hx-get="router.php?view=fichador_admin&section=cierres" hx-target="#main-content" hx-swap="innerHTML" class="flex items-center gap-2">
                <label class="label-mono text-[9px] text-secondary">Empleado</label>
                <select name="closures_user_id" onchange="this.form.requestSubmit()" class="bg-neutral px-2 py-1.5 rounded-xs text-[11px] border border-secondary/20 focus:border-tertiary outline-hidden">
                    <option value="0" <?php echo $closuresUserId === 0 ? 'selected' : ''; ?>>Todos los empleados</option>
                    <?php foreach ($staffRows as $srow): ?>
                        <?php $srowUid = (int) ($srow['user_id'] ?? 0); ?>
                        <option value="<?php echo $srowUid; ?>" <?php echo $closuresUserId === $srowUid ? 'selected' : ''; ?>><?php echo s((string) ($srow['user_name'] ?? ('Usuario #' . $srowUid))); ?></option>
                    <?php endforeach; ?>
                </select>
            </form>
        </div>
        <div class="overflow-x-auto max-h-[300px]">
            <table class="w-full text-left border-collapse min-w-[980px]">
                <thead><tr class="bg-neutral/30 border-b border-secondary/10"><th class="px-4 py-3 label-mono text-secondary">Fecha</th><th class="px-4 py-3 label-mono text-secondary">Empleado</th><th class="px-4 py-3 label-mono text-secondary">Plan</th><th class="px-4 py-3 label-mono text-secondary">Observado</th><th class="px-4 py-3 label-mono text-secondary">Retraso</th><th class="px-4 py-3 label-mono text-secondary">Exceso plan</th><th class="px-4 py-3 label-mono text-secondary">Noct.</th><th class="px-4 py-3 label-mono text-secondary">Registro</th></tr></thead>
                <tbody class="divide-y divide-secondary/10">
                <?php if (empty($dailySummaryRows)): ?>
                    <tr><td colspan="8" class="px-4 py-8 text-center label-mono text-[10px] text-secondary"><?php echo $closuresUserId > 0 ? 'Este empleado no tiene cierres diarios todavía.' : 'Sin cierres diarios todavía.'; ?></td></tr>
                <?php else: foreach ($dailySummaryRows as $ds): ?>
                    <tr>
                        <td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo s((string) ($ds['work_date'] ?? '')); ?></td>
                        <td class="px-4 py-3 text-sm text-primary"><?php echo s((string) ($ds['user_name'] ?? ('Usuario #' . (int) ($ds['user_id'] ?? 0)))); ?></td>
                        <td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo (int) ($ds['planned_minutes'] ?? 0); ?> min</td>
                        <td class="px-4 py-3 label-mono text-[10px] text-primary"><?php echo (int) ($ds['worked_minutes'] ?? 0); ?> min</td>
                        <td class="px-4 py-3 label-mono text-[10px] <?php echo ((int) ($ds['late_minutes'] ?? 0)) > 0 ? 'text-amber-700' : 'text-secondary'; ?>"><?php echo (int) ($ds['late_minutes'] ?? 0); ?> min</td>
                        <td class="px-4 py-3 label-mono text-[10px] <?php echo ((int) ($ds['extra_minutes'] ?? 0)) > 0 ? 'text-emerald-700' : 'text-secondary'; ?>"><?php echo (int) ($ds['extra_minutes'] ?? 0); ?> min</td>
                        <td class="px-4 py-3 label-mono text-[10px] <?php echo ((int) ($ds['night_minutes'] ?? 0)) > 0 ? 'text-blue-700' : 'text-secondary'; ?>"><?php echo (int) ($ds['night_minutes'] ?? 0); ?> min</td>
                        <td class="px-4 py-3 label-mono text-[10px] <?php echo (int) ($ds['is_incomplete'] ?? 0) === 1 ? 'text-amber-700' : 'text-secondary'; ?>"><?php echo (int) ($ds['is_incomplete'] ?? 0) === 1 ? 'Incompleto' : 'Completo'; ?></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($currentSection === 'incidencias'): ?>
    <div class="bg-surface rounded-lg border border-secondary/10 shadow-xs overflow-hidden">
        <div class="px-6 py-4 border-b border-secondary/10 bg-neutral/20">
            <p class="label-mono text-[10px] text-secondary">Solicitudes pendientes</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse min-w-[980px]">
                <thead>
                    <tr class="bg-neutral/40 border-b border-secondary/10">
                        <th class="px-6 py-4 label-mono text-secondary">Usuario</th>
                        <th class="px-6 py-4 label-mono text-secondary">Tipo</th>
                        <th class="px-6 py-4 label-mono text-secondary">Rango</th>
                        <th class="px-6 py-4 label-mono text-secondary">Notas</th>
                        <th class="px-6 py-4 label-mono text-secondary text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-secondary/10">
                    <?php if (empty($pendingAbsences)): ?>
                        <tr><td colspan="5" class="px-6 py-10 text-center label-mono text-[10px] text-secondary">No hay solicitudes pendientes.</td></tr>
                    <?php else: ?>
                        <?php foreach ($pendingAbsences as $row): ?>
                            <tr>
                                <td class="px-6 py-4">
                                    <p class="font-semibold text-primary"><?php echo s((string) ($row['user_name'] ?? ('Usuario #' . (int) ($row['user_id'] ?? 0)))); ?></p>
                                    <p class="label-mono text-[9px] text-secondary"><?php echo s((string) ($row['user_email'] ?? '')); ?></p>
                                </td>
                                <td class="px-6 py-4 label-mono text-[10px] text-primary"><?php echo s((string) ucfirst((string) ($row['absence_type'] ?? 'ausencia'))); ?></td>
                                <td class="px-6 py-4 label-mono text-[10px] text-secondary"><?php echo s(trim((string) ($row['start_date'] ?? '') . ' ' . (string) ($row['start_time'] ?? ''))) . ' - ' . s(trim((string) ($row['end_date'] ?? '') . ' ' . (string) ($row['end_time'] ?? ''))); ?></td>
                                <td class="px-6 py-4 text-sm text-secondary"><?php echo s((string) ($row['notes'] ?? '')); ?></td>
                                <td class="px-6 py-4 text-right">
                                    <form hx-post="router.php?view=fichador_admin&action=review_absence&section=incidencias" hx-target="#main-content" hx-swap="innerHTML" class="inline-flex items-center gap-2">
                                        <input type="hidden" name="absence_id" value="<?php echo (int) ($row['id'] ?? 0); ?>">
                                        <input type="text" name="review_notes" placeholder="Motivo (opcional)" class="bg-neutral px-2 py-1 rounded-xs text-[11px] border border-secondary/20 focus:border-tertiary outline-hidden w-40">
                                        <button type="submit" name="status" value="approved" class="px-3 py-1 rounded-xs label-mono text-[9px] border bg-emerald-500/10 border-emerald-500/30 text-emerald-700 hover:bg-emerald-500/20">Aprobar</button>
                                        <button type="submit" name="status" value="rejected" class="px-3 py-1 rounded-xs label-mono text-[9px] border bg-red-500/10 border-red-500/30 text-red-700 hover:bg-red-500/20">Rechazar</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="bg-surface rounded-lg border border-secondary/10 shadow-xs overflow-hidden">
        <div class="px-6 py-4 border-b border-secondary/10 bg-neutral/20">
            <p class="label-mono text-[10px] text-secondary">Histórico reciente</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse min-w-[680px]">
                <thead>
                    <tr class="bg-neutral/40 border-b border-secondary/10">
                        <th class="px-6 py-4 label-mono text-secondary">Usuario</th>
                        <th class="px-6 py-4 label-mono text-secondary">Tipo</th>
                        <th class="px-6 py-4 label-mono text-secondary">Rango</th>
                        <th class="px-6 py-4 label-mono text-secondary">Estado</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-secondary/10">
                    <?php if (empty($recentAbsences)): ?>
                        <tr><td colspan="4" class="px-6 py-8 text-center label-mono text-[10px] text-secondary">Sin datos.</td></tr>
                    <?php else: ?>
                        <?php foreach ($recentAbsences as $row): ?>
                            <?php $status = (string) ($row['status'] ?? 'pending'); ?>
                            <tr>
                                <td class="px-6 py-4 label-mono text-[10px] text-primary"><?php echo s((string) ($row['user_name'] ?? 'Usuario')); ?></td>
                                <td class="px-6 py-4 label-mono text-[10px] text-secondary"><?php echo s((string) ucfirst((string) ($row['absence_type'] ?? 'ausencia'))); ?></td>
                                <td class="px-6 py-4 label-mono text-[10px] text-secondary"><?php echo s((string) ($row['start_date'] ?? '')) . ' - ' . s((string) ($row['end_date'] ?? '')); ?></td>
                                <td class="px-6 py-4"><span class="inline-flex px-2 py-1 rounded-xs label-mono text-[9px] <?php echo $statusClass($status); ?>"><?php echo s($status); ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($currentSection === 'integraciones'): ?>
    <section class="bg-surface rounded-lg border border-secondary/10 p-6 space-y-4" aria-labelledby="fichador-integraciones-title">
        <h3 id="fichador-integraciones-title" class="font-display font-bold text-primary">Equipos de fichaje</h3>
        <p class="text-sm text-secondary">El registro de jornada ya forma parte del core. Los conectores físicos se habilitarán por modelo y firmware tras verificar la recepción y conciliación de eventos. Ningún equipo de esta lista está conectado todavía.</p>
        <div class="grid gap-3 md:grid-cols-3">
            <article class="rounded-md border border-secondary/20 p-4 space-y-2">
                <h4 class="font-display font-bold text-primary">Hikvision DS-K1T804AMF</h4>
                <p class="text-sm text-secondary">Protocolo documentado: ISAPI. Conector pendiente de validar con el equipo.</p>
            </article>
            <article class="rounded-md border border-secondary/20 p-4 space-y-2">
                <h4 class="font-display font-bold text-primary">Hikvision DS-K1T805MBFWX</h4>
                <p class="text-sm text-secondary">Integración ISAPI sujeta a la versión de firmware. Conector pendiente de validar.</p>
            </article>
            <article class="rounded-md border border-secondary/20 p-4 space-y-2">
                <h4 class="font-display font-bold text-primary">Anviz C2 Pro</h4>
                <p class="text-sm text-secondary">Vía documentada: API de CrossChex Cloud. API REST directa del terminal pendiente de confirmar.</p>
            </article>
        </div>
        <p class="text-sm text-secondary">Para el registro laboral se priorizará tarjeta o código personal. La integración no transferirá huellas ni plantillas biométricas al CRM.</p>
    </section>
    <?php endif; ?>
</div>

<script>
(function () {
    if (window.__fichadorAdminEditBound) return;
    window.__fichadorAdminEditBound = true;
    const setField = (form, name, value) => {
        const input = form.querySelector('[name="' + name + '"]');
        if (!input) return;
        if (input.type === 'checkbox') {
            input.checked = value === '1' || value === 1 || value === true;
        } else {
            input.value = value == null ? '' : String(value);
        }
    };

    const fillFieldIfPristine = (form, name, value) => {
        const input = form.querySelector('[name="' + name + '"]');
        if (!input) return;
        const nextValue = value == null ? '' : String(value);
        const currentValue = input.value == null ? '' : String(input.value);
        const autofilledValue = input.dataset.autofilledValue || '';
        if (currentValue !== '' && currentValue !== autofilledValue) {
            return;
        }
        input.value = nextValue;
        input.dataset.autofilledValue = nextValue;
    };

    const applyUserPrefill = (form, selectedOption) => {
        if (!form || !selectedOption || !selectedOption.value) return;
        fillFieldIfPristine(form, 'legal_first_name', selectedOption.dataset.legalFirstName || '');
        fillFieldIfPristine(form, 'legal_surnames', selectedOption.dataset.legalSurnames || '');
        fillFieldIfPristine(form, 'legal_document_type', selectedOption.dataset.legalDocumentType || 'dni');
        fillFieldIfPristine(form, 'legal_document_number', selectedOption.dataset.legalDocumentNumber || '');
        fillFieldIfPristine(form, 'contact_email', selectedOption.dataset.email || '');
        fillFieldIfPristine(form, 'address_line1', selectedOption.dataset.addressLine1 || '');
        fillFieldIfPristine(form, 'address_country_code', selectedOption.dataset.addressCountryCode || 'ES');
    };

    const fillEmployeeFromDataset = (form, ds) => {
        setField(form, 'employee_code', ds.code || '');
        setField(form, 'team_name', ds.team || '');
        setField(form, 'contract_type', ds.contract || '');
        const partTime = form.querySelector('[name="is_part_time"]');
        if (partTime) partTime.checked = ds.isPartTime === '1';
        setField(form, 'employment_status', ds.status || 'active');
        setField(form, 'schedule_id', ds.scheduleId || '0');
        setField(form, 'weekly_hours', ds.weeklyHours || '40');
        setField(form, 'start_date', ds.startDate || '');
        setField(form, 'end_date', ds.endDate || '');
        setField(form, 'notes', ds.notes || '');
        setField(form, 'legal_first_name', ds.legalFirstName || '');
        setField(form, 'legal_surnames', ds.legalSurnames || '');
        setField(form, 'legal_document_type', ds.legalDocumentType || 'dni');
        setField(form, 'legal_document_number', ds.legalDocumentNumber || '');
        setField(form, 'contact_email', ds.contactEmail || '');
        setField(form, 'address_line1', ds.addressLine1 || '');
        setField(form, 'address_postal_code', ds.addressPostalCode || '');
        setField(form, 'address_locality', ds.addressLocality || '');
        setField(form, 'address_country_code', ds.addressCountryCode || 'ES');
    };

    // Delegación en document: HTMX reemplaza #main-content y los nodos cambian.
    document.addEventListener('input', function (event) {
        const field = event.target;
        if (!(field instanceof HTMLElement) || !field.closest) return;
        const form = field.closest('#fichador-employee-form');
        if (!form) return;
        if ('autofilledValue' in field.dataset && 'value' in field && String(field.value) !== String(field.dataset.autofilledValue || '')) {
            delete field.dataset.autofilledValue;
        }
    });

    document.addEventListener('change', function (event) {
        const field = event.target;
        if (!(field instanceof HTMLElement) || !field.closest) return;
        const form = field.closest('#fichador-employee-form');
        if (!form) return;

        if ('autofilledValue' in field.dataset && 'value' in field && String(field.value) !== String(field.dataset.autofilledValue || '')) {
            delete field.dataset.autofilledValue;
        }

        if (field.matches('select[name="user_id"]')) {
            const userSelect = field;
            const selectedOption = userSelect.options[userSelect.selectedIndex] || null;
            // Si el usuario ya es empleado RRHH, recupera su ficha completa
            // (CP, localidad, notas...) desde el botón Editar del listado.
            const existingBtn = userSelect.value
                ? document.querySelector('.fichador-edit-employee[data-user-id="' + userSelect.value + '"]')
                : null;
            if (existingBtn) {
                fillEmployeeFromDataset(form, existingBtn.dataset);
            } else {
                applyUserPrefill(form, selectedOption);
            }
        }
    });

    document.addEventListener('click', function (event) {
        const target = event.target;
        if (!target || !target.closest) return;

        const accordionToggle = target.closest('.fichador-accordion-toggle');
        if (accordionToggle) {
            const targetId = accordionToggle.dataset.target;
            const content = targetId ? document.getElementById(targetId) : null;
            const chevron = accordionToggle.querySelector('.fichador-accordion-chevron');
            if (content) content.classList.toggle('hidden');
            if (chevron) chevron.classList.toggle('rotate-180');
            return;
        }

        const expandAccordion = (contentId) => {
            const content = document.getElementById(contentId);
            if (content) content.classList.remove('hidden');
        };

        const scheduleBtn = target.closest('.fichador-edit-schedule');
        if (scheduleBtn) {
            const form = document.getElementById('fichador-schedule-form');
            if (!form) return;
            expandAccordion('fichador-acc-horario');
            setField(form, 'schedule_id', scheduleBtn.dataset.id || '0');
            setField(form, 'name', scheduleBtn.dataset.name || '');
            setField(form, 'start_time', scheduleBtn.dataset.start || '09:00');
            setField(form, 'end_time', scheduleBtn.dataset.end || '18:00');
            setField(form, 'split_start_time', scheduleBtn.dataset.splitStart || '');
            setField(form, 'split_end_time', scheduleBtn.dataset.splitEnd || '');
            setField(form, 'break_minutes', scheduleBtn.dataset.break || '0');
            setField(form, 'break_is_paid', scheduleBtn.dataset.breakIsPaid || '0');
            setField(form, 'custom_intervals', scheduleBtn.dataset.customIntervals || '');
            setField(form, 'tolerance_minutes', scheduleBtn.dataset.tolerance || '10');
            setField(form, 'is_night_shift', scheduleBtn.dataset.night || '0');
            setField(form, 'is_active', scheduleBtn.dataset.active || '1');
            form.scrollIntoView({ behavior: 'smooth', block: 'center' });
            return;
        }

        const employeeBtn = target.closest('.fichador-edit-employee');
        if (employeeBtn) {
            const form = document.getElementById('fichador-employee-form');
            if (!form) return;
            expandAccordion('fichador-acc-empleado');
            setField(form, 'user_id', employeeBtn.dataset.userId || '');
            fillEmployeeFromDataset(form, employeeBtn.dataset);
            form.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    });
})();
</script>
