<?php
/**
 * Adaptador móvil de Fichador.
 *
 * Este archivo es cargado solo por StaffModulesResource después de validar
 * sesión, módulo activo, acceso de grupo, permiso y método declarados.
 */

require_once __DIR__ . '/../actions/_schema.php';
require_once __DIR__ . '/../actions/_identity.php';
require_once __DIR__ . '/../actions/_audit.php';
require_once __DIR__ . '/../actions/_geo_policy.php';
require_once __DIR__ . '/../actions/_validation.php';
require_once __DIR__ . '/../actions/_clock_persistence.php';
require_once __DIR__ . '/../actions/_daily_close.php';
require_once __DIR__ . '/../actions/_channel_policy.php';

return static function (array $context): array {
    /** @var PDO $pdo */
    $pdo = $context['pdo'];
    $session = is_array($context['session'] ?? null) ? $context['session'] : [];
    $payload = is_array($context['payload'] ?? null) ? $context['payload'] : [];
    $operation = (string) ($context['operation'] ?? '');
    $userId = (int) ($session['user_id'] ?? 0);
    if ($userId <= 0) {
        return ['_error' => 'Sesión staff inválida.', '_status' => 401];
    }

    fichador_ensure_schema($pdo);

    $settings = static function () use ($pdo): array {
        $defaults = fichador_geo_policy_from_settings_row(null);
        $stmt = $pdo->query('SELECT geolocation_required, max_accuracy_meters, geofence_enabled, geofence_radius_meters, geofence_center_lat, geofence_center_lng FROM time_clock_settings ORDER BY id ASC LIMIT 1');
        $row = $stmt ? $stmt->fetch(PDO::FETCH_ASSOC) : null;
        if (!is_array($row)) {
            return $defaults;
        }
        return fichador_geo_policy_from_settings_row($row);
    };

    $nextAction = static function (string $state): string {
        return match ($state) {
            'in', 'break_end' => 'break_start_or_out',
            'break_start' => 'break_end',
            default => 'in',
        };
    };

    $history = static function (int $limit = 20) use ($pdo, $userId): array {
        $stmt = $pdo->prepare('SELECT id, clock_type, clocked_at, timezone, latitude, longitude, accuracy_meters FROM time_clock_entries WHERE user_id = :user_id ORDER BY clocked_at DESC, id DESC LIMIT :limit');
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', max(1, min(100, $limit)), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    };

    $legalRecords = static function (array $request) use ($pdo, $userId): array {
        $today = date('Y-m-d');
        $retentionFrom = date('Y-m-d', strtotime('-4 years'));
        $from = trim((string) ($request['from'] ?? date('Y-m-d', strtotime('-30 days'))));
        $until = trim((string) ($request['until'] ?? $today));
        if (!fichador_valid_date($from) || !fichador_valid_date($until) || $from > $until) {
            return ['_error' => 'El periodo de consulta no es válido.', '_status' => 422];
        }
        if ($from < $retentionFrom) {
            $from = $retentionFrom;
        }
        if ($until > $today) {
            $until = $today;
        }
        $limit = max(1, min(200, (int) ($request['limit'] ?? 100)));
        $stmt = $pdo->prepare('SELECT id, clock_type, clocked_at, timezone, notes, chain_hash FROM time_clock_entries WHERE user_id = :user_id AND DATE(clocked_at) >= :from_date AND DATE(clocked_at) <= :until_date ORDER BY clocked_at DESC, id DESC LIMIT :limit');
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':from_date', $from, PDO::PARAM_STR);
        $stmt->bindValue(':until_date', $until, PDO::PARAM_STR);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return [
            'period_start' => $from,
            'period_end' => $until,
            'retention_start' => $retentionFrom,
            'retention_years' => 4,
            'items' => $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [],
        ];
    };

    $todaySummary = static function () use ($pdo, $userId): array {
        $today = date('Y-m-d');
        $yesterday = date('Y-m-d', strtotime($today . ' -1 day'));
        $stmt = $pdo->prepare('SELECT id, clock_type, clocked_at FROM time_clock_entries WHERE user_id = :user_id AND clocked_at >= :from_date ORDER BY clocked_at ASC, id ASC');
        $stmt->execute([':user_id' => $userId, ':from_date' => $yesterday . ' 00:00:00']);
        $events = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $todayStart = strtotime($today . ' 00:00:00');
        $now = time();
        $worked = 0;
        foreach ([$yesterday, $today] as $groupDate) {
            $group = fichador_work_segments($events, $groupDate);
            $segments = $group['segments'];
            if ($group['open_at'] !== null && $now > $group['open_at']) {
                $segments[] = [$group['open_at'], $now];
            }
            foreach ($segments as [$from, $until]) {
                $start = $todayStart !== false ? max($from, (int) $todayStart) : $from;
                $end = min($until, $now);
                if ($end > $start) {
                    $worked += (int) floor(($end - $start) / 60);
                }
            }
        }
        return ['work_date' => $today, 'worked_minutes' => $worked];
    };

    $absences = static function () use ($pdo, $userId): array {
        $stmt = $pdo->prepare('SELECT id, absence_type, start_date, start_time, end_date, end_time, status, notes, review_notes, created_at FROM time_clock_absences WHERE user_id = :user_id ORDER BY created_at DESC, id DESC LIMIT 30');
        $stmt->execute([':user_id' => $userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    };

    $incidents = static function () use ($pdo, $userId): array {
        $stmt = $pdo->prepare("SELECT id, action, after_json, performed_at FROM time_clock_audit_log WHERE entity_type = 'time_clock_worker_incident' AND performed_by = :user_id ORDER BY performed_at DESC, id DESC LIMIT 20");
        $stmt->execute([':user_id' => $userId]);
        $items = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $data = json_decode((string) ($row['after_json'] ?? ''), true);
            $items[] = [
                'id' => (int) ($row['id'] ?? 0),
                'incident_type' => (string) ($data['incident_type'] ?? 'incidencia'),
                'incident_date' => (string) ($data['incident_date'] ?? ''),
                'details' => (string) ($data['details'] ?? ''),
                'status' => 'reported',
                'reported_at' => (string) ($row['performed_at'] ?? ''),
            ];
        }
        return $items;
    };

    $monthSummary = static function () use ($pdo, $userId): array {
        $monthStart = date('Y-m-01');
        $stmt = $pdo->prepare('SELECT COUNT(*) AS closed_days, COALESCE(SUM(planned_minutes), 0) AS planned_minutes, COALESCE(SUM(worked_minutes), 0) AS worked_minutes, COALESCE(SUM(late_minutes), 0) AS late_minutes, COALESCE(SUM(extra_minutes), 0) AS extra_minutes FROM time_clock_daily_summary WHERE user_id = :user_id AND work_date >= :month_start');
        $stmt->execute([':user_id' => $userId, ':month_start' => $monthStart]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        return [
            'month_start' => $monthStart,
            'closed_days' => (int) ($row['closed_days'] ?? 0),
            'planned_minutes' => (int) ($row['planned_minutes'] ?? 0),
            'worked_minutes' => (int) ($row['worked_minutes'] ?? 0),
            'late_minutes' => (int) ($row['late_minutes'] ?? 0),
            'extra_minutes' => (int) ($row['extra_minutes'] ?? 0),
        ];
    };

    $upcomingShifts = static function () use ($pdo, $userId): array {
        $from = date('Y-m-d');
        $until = date('Y-m-d', strtotime('+14 days'));
        $stmt = $pdo->prepare('SELECT sh.work_date, sh.planned_start, sh.planned_end, sh.status, sh.notes, sc.name AS schedule_name FROM time_clock_shifts sh LEFT JOIN time_clock_schedules sc ON sc.id = sh.schedule_id WHERE sh.user_id = :user_id AND sh.work_date >= :from_date AND sh.work_date <= :until_date ORDER BY sh.work_date ASC LIMIT 15');
        $stmt->execute([':user_id' => $userId, ':from_date' => $from, ':until_date' => $until]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    };

    $employmentProfile = static function () use ($pdo, $userId): array {
        $stmt = $pdo->prepare('SELECT s.employee_code, s.team_name, s.contract_type, s.employment_status, s.weekly_hours, s.start_date, s.legal_first_name, s.legal_surnames, s.legal_document_type, s.legal_document_number, s.legal_identity_locked_at, sc.name AS schedule_name, sc.start_time, sc.end_time, sc.split_start_time, sc.split_end_time, sc.break_minutes FROM time_clock_staff s LEFT JOIN time_clock_schedules sc ON sc.id = s.schedule_id WHERE s.user_id = :user_id LIMIT 1');
        $stmt->execute([':user_id' => $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $document = (string) ($row['legal_document_number'] ?? '');
        return [
            'legal_name' => trim((string) ($row['legal_first_name'] ?? '') . ' ' . (string) ($row['legal_surnames'] ?? '')),
            'document_type' => strtoupper((string) ($row['legal_document_type'] ?? '')),
            'document_masked' => $document === '' ? '' : str_repeat('•', max(0, strlen($document) - 4)) . substr($document, -4),
            'identity_locked' => (string) ($row['legal_identity_locked_at'] ?? '') !== '',
            'employee_code' => (string) ($row['employee_code'] ?? ''),
            'team_name' => (string) ($row['team_name'] ?? ''),
            'contract_type' => (string) ($row['contract_type'] ?? ''),
            'employment_status' => (string) ($row['employment_status'] ?? ''),
            'weekly_hours' => (float) ($row['weekly_hours'] ?? 0),
            'start_date' => (string) ($row['start_date'] ?? ''),
            'schedule_name' => (string) ($row['schedule_name'] ?? ''),
            'start_time' => (string) ($row['start_time'] ?? ''),
            'end_time' => (string) ($row['end_time'] ?? ''),
            'split_start_time' => (string) ($row['split_start_time'] ?? ''),
            'split_end_time' => (string) ($row['split_end_time'] ?? ''),
            'break_minutes' => (int) ($row['break_minutes'] ?? 0),
        ];
    };

    if ($operation === 'dashboard') {
        $last = $history(1);
        $state = (string) ($last[0]['clock_type'] ?? 'out');
        if (!in_array($state, ['in', 'out', 'break_start', 'break_end'], true)) {
            $state = 'out';
        }
        return [
            'state' => $state,
            'next_action' => $nextAction($state),
            'location_policy' => $settings(),
            'today' => $todaySummary(),
            'history' => $history(),
            'absences' => $absences(),
            'incidents' => $incidents(),
            'month_summary' => $monthSummary(),
            'upcoming_shifts' => $upcomingShifts(),
            'employment_profile' => $employmentProfile(),
            'compliance' => [
                'record_retention_years' => 4,
                'records_available_from' => date('Y-m-d', strtotime('-4 years')),
                'records_editable_by_worker' => false,
                'server_time_authoritative' => true,
            ],
        ];
    }

    if ($operation === 'report') {
        $from = date('Y-m-d', strtotime('-29 days'));
        $stmt = $pdo->prepare('SELECT work_date, planned_minutes, worked_minutes, late_minutes, extra_minutes, night_minutes, is_incomplete, shift_status, closed_at FROM time_clock_daily_summary WHERE user_id = :user_id AND work_date >= :from_date ORDER BY work_date DESC');
        $stmt->execute([':user_id' => $userId, ':from_date' => $from]);
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        return ['period_start' => $from, 'items' => $items, 'today' => $todaySummary(), 'month_summary' => $monthSummary(), 'upcoming_shifts' => $upcomingShifts()];
    }

    if ($operation === 'records') {
        return $legalRecords($payload);
    }

    if ($operation === 'incident_create') {
        $type = strtolower(trim((string) ($payload['incident_type'] ?? '')));
        $date = trim((string) ($payload['incident_date'] ?? ''));
        $details = trim((string) ($payload['details'] ?? ''));
        if (!in_array($type, ['missing_entry', 'missing_exit', 'technical_issue', 'other'], true)
            || !fichador_valid_date($date)
            || $details === '') {
            return ['_error' => 'Indica el tipo, fecha y detalle de la incidencia.', '_status' => 422];
        }
        $incident = [
            'incident_type' => $type,
            'incident_date' => $date,
            'details' => mb_substr($details, 0, 1000, 'UTF-8'),
            'source' => 'staff_mobile',
        ];
        fichador_audit_log(
            $pdo,
            'time_clock_worker_incident',
            (string) $userId,
            'incident_reported',
            null,
            $incident,
            'Solicitud de incidencia enviada por el trabajador.',
            $userId
        );
        return ['status' => 'reported'];
    }

    if ($operation === 'absence_create') {
        $type = strtolower(trim((string) ($payload['absence_type'] ?? '')));
        $startDate = trim((string) ($payload['start_date'] ?? ''));
        $startTime = trim((string) ($payload['start_time'] ?? ''));
        $endDate = trim((string) ($payload['end_date'] ?? ''));
        $endTime = trim((string) ($payload['end_time'] ?? ''));
        $notes = trim((string) ($payload['notes'] ?? ''));
        if (!in_array($type, ['baja', 'ausencia', 'vacaciones', 'permiso'], true)
            || !fichador_valid_absence_range($startDate, $endDate, $startTime, $endTime)) {
            return ['_error' => 'Los datos de la ausencia no son válidos.', '_status' => 422];
        }
        $stmt = $pdo->prepare('INSERT INTO time_clock_absences (user_id, absence_type, start_date, start_time, end_date, end_time, notes, status) VALUES (:user_id, :absence_type, :start_date, :start_time, :end_date, :end_time, :notes, :status)');
        $stmt->execute([
            ':user_id' => $userId,
            ':absence_type' => $type,
            ':start_date' => $startDate,
            ':start_time' => $startTime !== '' ? $startTime : null,
            ':end_date' => $endDate,
            ':end_time' => $endTime !== '' ? $endTime : null,
            ':notes' => $notes !== '' ? mb_substr($notes, 0, 500, 'UTF-8') : null,
            ':status' => 'pending',
        ]);
        return ['id' => (int) $pdo->lastInsertId(), 'status' => 'pending'];
    }

    if ($operation !== 'clock') {
        return ['_error' => 'Operación no soportada.', '_status' => 404];
    }
    if (!fichador_clock_channel_enabled($pdo, 'crm')) {
        return ['_error' => 'El fichaje desde CRM está desactivado.', '_status' => 403];
    }

    $clockType = strtolower(trim((string) ($payload['clock_type'] ?? '')));
    if (!in_array($clockType, ['in', 'out', 'break_start', 'break_end'], true)) {
        return ['_error' => 'Tipo de fichaje inválido.', '_status' => 422];
    }
    $identityCheck = fichador_require_legal_identity($pdo, $userId);
    if (!$identityCheck['ok'] || !is_array($identityCheck['identity'])) {
        return ['_error' => $identityCheck['error'], '_status' => 422];
    }
    $identitySnapshot = fichador_legal_identity_snapshot($identityCheck['identity']);
    foreach (['latitude', 'longitude', 'accuracy_meters'] as $numericField) {
        if (array_key_exists($numericField, $payload) && $payload[$numericField] !== null && $payload[$numericField] !== '' && !is_numeric($payload[$numericField])) {
            return ['_error' => 'Las coordenadas o la precisión GPS no son válidas.', '_status' => 422];
        }
    }
    $latitude = is_numeric($payload['latitude'] ?? null) ? (float) $payload['latitude'] : null;
    $longitude = is_numeric($payload['longitude'] ?? null) ? (float) $payload['longitude'] : null;
    $accuracy = is_numeric($payload['accuracy_meters'] ?? null) ? (float) $payload['accuracy_meters'] : null;
    if (!fichador_valid_geo_point($latitude, $longitude, $accuracy)) {
        return ['_error' => 'Las coordenadas o la precisión GPS no son válidas.', '_status' => 422];
    }
    $policy = $settings();
    if (($policy['geo_capture_required'] && ($latitude === null || $longitude === null))
        || ($policy['accuracy_required'] && $accuracy === null)) {
        return ['_error' => 'Debes permitir geolocalización precisa para fichar.', '_status' => 422];
    }
    if ($policy['accuracy_required'] && $accuracy !== null && $policy['max_accuracy_meters'] > 0 && $accuracy > $policy['max_accuracy_meters']) {
        return ['_error' => 'La precisión de ubicación es insuficiente.', '_status' => 422];
    }
    if ($policy['geofence_enabled'] && $latitude !== null && $longitude !== null && $policy['geofence_center_lat'] !== null && $policy['geofence_center_lng'] !== null) {
        $latDelta = deg2rad($policy['geofence_center_lat'] - $latitude);
        $lngDelta = deg2rad($policy['geofence_center_lng'] - $longitude);
        $a = sin($latDelta / 2) ** 2 + cos(deg2rad($latitude)) * cos(deg2rad($policy['geofence_center_lat'])) * sin($lngDelta / 2) ** 2;
        $distance = 6371000 * 2 * atan2(sqrt($a), sqrt(1 - $a));
        if ($distance > $policy['geofence_radius_meters']) {
            return ['_error' => 'Estás fuera del perímetro permitido para fichar.', '_status' => 422];
        }
    }

    $timezone = trim((string) ($payload['timezone'] ?? 'UTC'));
    $notes = trim((string) ($payload['notes'] ?? ''));
    $recorded = fichador_record_clock_entry($pdo, $userId, $clockType, [
        'legal_name_snapshot' => $identitySnapshot['name'],
        'legal_document_snapshot' => $identitySnapshot['document'],
        'legal_identity_version' => 1,
        'entry_source' => 'mobile',
        'timezone' => $timezone !== '' ? mb_substr($timezone, 0, 64, 'UTF-8') : 'UTC',
        'latitude' => $latitude,
        'longitude' => $longitude,
        'accuracy_meters' => $accuracy,
        'source_ip' => mb_substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 64, 'UTF-8'),
        'user_agent' => mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255, 'UTF-8'),
        'notes' => $notes !== '' ? mb_substr($notes, 0, 500, 'UTF-8') : null,
        'new_shift' => (int) ($payload['new_shift'] ?? 0) === 1 ? 1 : 0,
    ]);
    if (($recorded['ok'] ?? false) !== true) {
        return ['_error' => (string) ($recorded['error'] ?? 'La secuencia de fichaje no es válida.'), '_status' => 422];
    }
    $row = is_array($recorded['row'] ?? null) ? $recorded['row'] : [];
    return [
        'entry_id' => (int) ($recorded['entry_id'] ?? 0),
        'clock_type' => $clockType,
        'clocked_at' => (string) ($row['clocked_at'] ?? ''),
        'timezone' => (string) ($row['timezone'] ?? 'UTC'),
        'receipt_hash' => (string) ($recorded['hash'] ?? ''),
        'server_time_authoritative' => true,
    ];
};
