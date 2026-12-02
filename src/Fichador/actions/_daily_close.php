<?php

declare(strict_types=1);

require_once __DIR__ . '/_schema.php';
require_once __DIR__ . '/_validation.php';
require_once __DIR__ . '/_clock_persistence.php';

/** @return array<int, array{0:int,1:int}> */
function fichador_planned_intervals(string $workDate, array $row, string $defaultStart, string $defaultEnd): array
{
    $toTimestamp = static function (string $date, string $time, ?int $after = null): ?int {
        if (!fichador_valid_time($time)) {
            return null;
        }
        $timestamp = strtotime($date . ' ' . $time . ':00');
        if ($timestamp === false) {
            return null;
        }
        if ($after !== null && $timestamp <= $after) {
            $timestamp = strtotime('+1 day', $timestamp);
        }
        return $timestamp === false ? null : (int) $timestamp;
    };

    $custom = json_decode((string) ($row['intervals_json'] ?? ''), true);
    if (is_array($custom) && $custom !== [] && empty($row['planned_start']) && empty($row['planned_end'])) {
        $intervals = [];
        $previousEnd = null;
        foreach ($custom as $pair) {
            if (!is_array($pair) || count($pair) !== 2 || !fichador_valid_time((string) $pair[0]) || !fichador_valid_time((string) $pair[1])) {
                return [];
            }
            $start = $toTimestamp($workDate, (string) $pair[0]);
            while ($start !== null && $previousEnd !== null && $start < $previousEnd) {
                $start = strtotime('+1 day', $start) ?: null;
            }
            $end = $start !== null ? strtotime(date('Y-m-d', $start) . ' ' . (string) $pair[1] . ':00') : false;
            if ($end !== false && $end <= $start) {
                $end = strtotime('+1 day', $end);
            }
            if ($start === null || $end === false || $end <= $start) {
                return [];
            }
            $intervals[] = [$start, (int) $end];
            $previousEnd = (int) $end;
        }
        return $intervals;
    }

    $plannedStart = trim((string) ($row['planned_start'] ?? ''));
    $plannedEnd = trim((string) ($row['planned_end'] ?? ''));
    $hasShiftOverride = $plannedStart !== '' || $plannedEnd !== '';
    $start = $plannedStart !== '' ? $plannedStart : trim((string) ($row['schedule_start'] ?? $defaultStart));
    $end = $plannedEnd !== '' ? $plannedEnd : trim((string) ($row['schedule_end'] ?? $defaultEnd));
    $startTs = $toTimestamp($workDate, $start);
    $endTs = $startTs !== null ? $toTimestamp($workDate, $end, $startTs) : null;
    if ($startTs === null || $endTs === null) {
        return [];
    }

    if (!$hasShiftOverride) {
        $splitStart = trim((string) ($row['split_start_time'] ?? ''));
        $splitEnd = trim((string) ($row['split_end_time'] ?? ''));
        if ($splitStart !== '' && $splitEnd !== '') {
            $splitStartTs = $toTimestamp($workDate, $splitStart, $endTs);
            $splitEndTs = $splitStartTs !== null ? $toTimestamp($workDate, $splitEnd, $splitStartTs) : null;
            if ($splitStartTs !== null && $splitEndTs !== null) {
                return [[$startTs, $endTs], [$splitStartTs, $splitEndTs]];
            }
        }
    }

    return [[$startTs, $endTs]];
}

/**
 * @param array<int, array<string, mixed>> $events
 * @return array{segments:array<int,array{0:int,1:int}>,first_in:?int,last_out:?int,open_at:?int,open_state:string,group_date:?string,last_event:?array<string,mixed>,incomplete:bool}
 */
function fichador_work_segments(array $events, string $workDate, bool $breakIsPaid = false): array
{
    $segments = [];
    $groupDate = null;
    $openAt = null;
    $firstIn = null;
    $lastOut = null;
    $state = '';
    $lastTargetEvent = null;
    $incomplete = false;
    $breakStartedAt = null;

    foreach ($events as $event) {
        $type = strtolower(trim((string) ($event['clock_type'] ?? '')));
        $timestamp = strtotime((string) ($event['clocked_at'] ?? ''));
        if ($timestamp === false) {
            continue;
        }
        $timestamp = (int) $timestamp;

        if ($type === 'in') {
            if ($groupDate === $workDate && $state !== 'out') {
                $incomplete = true;
            }
            $groupDate = date('Y-m-d', $timestamp);
            $openAt = $timestamp;
            $breakStartedAt = null;
            $state = 'in';
            if ($groupDate === $workDate) {
                $firstIn = $firstIn === null ? $timestamp : min($firstIn, $timestamp);
                $lastTargetEvent = $event;
            }
            continue;
        }

        if ($groupDate === null) {
            continue;
        }
        if ($groupDate === $workDate) {
            $lastTargetEvent = $event;
        }

        if ($type === 'break_start') {
            if ($groupDate === $workDate && $openAt !== null && $timestamp > $openAt) {
                $segments[] = [$openAt, $timestamp];
            }
            $openAt = null;
            $breakStartedAt = $timestamp;
            $state = 'break_start';
        } elseif ($type === 'break_end') {
            if ($breakIsPaid && $groupDate === $workDate && $breakStartedAt !== null && $timestamp > $breakStartedAt) {
                $segments[] = [$breakStartedAt, $timestamp];
            }
            $breakStartedAt = null;
            $openAt = $timestamp;
            $state = 'break_end';
        } elseif ($type === 'out') {
            if ($groupDate === $workDate && $openAt !== null && $timestamp > $openAt) {
                $segments[] = [$openAt, $timestamp];
            }
            if ($groupDate === $workDate) {
                $lastOut = $timestamp;
            }
            $groupDate = null;
            $openAt = null;
            $breakStartedAt = null;
            $state = 'out';
        }
    }

    return [
        'segments' => $segments,
        'first_in' => $firstIn,
        'last_out' => $lastOut,
        'open_at' => $groupDate === $workDate ? $openAt : null,
        'open_state' => $groupDate === $workDate ? $state : '',
        'group_date' => $groupDate,
        'last_event' => $lastTargetEvent,
        'incomplete' => $incomplete || ($groupDate === $workDate && $state !== 'out'),
    ];
}

/** @param array<int, array{0:int,1:int}> $segments */
function fichador_night_minutes(array $segments): int
{
    $total = 0;
    foreach ($segments as [$start, $end]) {
        for ($cursor = strtotime(date('Y-m-d 00:00:00', $start)); $cursor !== false && $cursor < $end; $cursor = strtotime('+1 day', $cursor)) {
            $morningEnd = strtotime('+6 hours', $cursor);
            $nightStart = strtotime('+22 hours', $cursor);
            $dayEnd = strtotime('+1 day', $cursor);
            foreach ([[$cursor, $morningEnd], [$nightStart, $dayEnd]] as [$nightFrom, $nightTo]) {
                $overlapStart = max($start, (int) $nightFrom);
                $overlapEnd = min($end, (int) $nightTo);
                if ($overlapEnd > $overlapStart) {
                    $total += (int) floor(($overlapEnd - $overlapStart) / 60);
                }
            }
        }
    }
    return $total;
}

function fichador_close_day(PDO $pdo, string $workDate, ?int $closedBy = null): array
{
    if (!fichador_valid_date($workDate) || $workDate > date('Y-m-d')) {
        return ['ok' => false, 'error' => 'Fecha de cierre inválida.'];
    }

    try {
        fichador_ensure_schema($pdo);
        $settingsStmt = $pdo->query('SELECT tolerance_minutes, workday_start, workday_end FROM time_clock_settings ORDER BY id ASC LIMIT 1');
        $settings = $settingsStmt ? ($settingsStmt->fetch(PDO::FETCH_ASSOC) ?: []) : [];
        $defaultTolerance = max(0, min(240, (int) ($settings['tolerance_minutes'] ?? 10)));
        $defaultStart = fichador_valid_time((string) ($settings['workday_start'] ?? '')) ? (string) $settings['workday_start'] : '09:00';
        $defaultEnd = fichador_valid_time((string) ($settings['workday_end'] ?? '')) ? (string) $settings['workday_end'] : '18:00';

        $staffStmt = $pdo->prepare(
            'SELECT s.user_id, sh.planned_start, sh.planned_end, sh.status AS shift_status,
                    sc.start_time AS schedule_start, sc.end_time AS schedule_end,
                    sc.split_start_time, sc.split_end_time, sc.break_minutes, sc.break_is_paid, sc.intervals_json,
                    sc.tolerance_minutes AS schedule_tolerance,
                    CASE WHEN EXISTS (
                        SELECT 1 FROM time_clock_absences a
                        WHERE a.user_id = s.user_id AND a.status = :approved_status
                          AND a.start_time IS NULL AND a.end_time IS NULL
                          AND a.start_date <= :absence_date_end AND a.end_date >= :absence_date_start
                    ) THEN 1 ELSE 0 END AS approved_absence
             FROM time_clock_staff s
             LEFT JOIN time_clock_shifts sh ON sh.user_id = s.user_id AND sh.work_date = :work_date
             LEFT JOIN time_clock_schedules sc ON sc.id = COALESCE(sh.schedule_id, s.schedule_id)
             WHERE s.employment_status = :employment_status
                OR EXISTS (SELECT 1 FROM time_clock_entries prior_entry WHERE prior_entry.user_id = s.user_id AND prior_entry.clocked_at >= :entry_start AND prior_entry.clocked_at < :entry_end)'
        );
        $staffStmt->execute([
            ':approved_status' => 'approved',
            ':absence_date_end' => $workDate,
            ':absence_date_start' => $workDate,
            ':work_date' => $workDate,
            ':employment_status' => 'active',
            ':entry_start' => $workDate . ' 00:00:00',
            ':entry_end' => date('Y-m-d', strtotime($workDate . ' +1 day')) . ' 00:00:00',
        ]);
        $staffRows = $staffStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $entriesStmt = $pdo->prepare(
            'SELECT id, user_id, legal_name_snapshot, legal_document_snapshot, legal_identity_version,
                    clock_type, clocked_at, timezone, latitude, longitude, accuracy_meters,
                    source_ip, user_agent, notes
             FROM time_clock_entries
             WHERE user_id = :user_id AND clocked_at >= :window_start AND clocked_at < :window_end
             ORDER BY clocked_at ASC, id ASC'
        );

        $summaryRows = [];
        foreach ($staffRows as $staffRow) {
            $userId = (int) ($staffRow['user_id'] ?? 0);
            if ($userId <= 0) {
                continue;
            }

            $intervals = fichador_planned_intervals($workDate, $staffRow, $defaultStart, $defaultEnd);
            $plannedMinutes = 0;
            foreach ($intervals as [$from, $until]) {
                $plannedMinutes += max(0, (int) floor(($until - $from) / 60));
            }
            $hasSplit = count($intervals) > 1;
            if (!$hasSplit && (int) ($staffRow['break_is_paid'] ?? 0) !== 1) {
                $plannedMinutes = max(0, $plannedMinutes - max(0, (int) ($staffRow['break_minutes'] ?? 0)));
            }

            $plannedStartTs = $intervals[0][0] ?? strtotime($workDate . ' ' . $defaultStart . ':00');
            $plannedEndTs = $intervals !== [] ? $intervals[count($intervals) - 1][1] : strtotime($workDate . ' ' . $defaultEnd . ':00');
            if ($plannedStartTs === false) {
                $plannedStartTs = null;
            }
            if ($plannedEndTs === false) {
                $plannedEndTs = null;
            }
            $spansNextDay = $plannedEndTs !== null && date('Y-m-d', (int) $plannedEndTs) > $workDate;
            $windowStart = $workDate . ' 00:00:00';
            $windowEnd = date('Y-m-d 00:00:00', strtotime($workDate . ' +2 days'));

            $entriesStmt->execute([':user_id' => $userId, ':window_start' => $windowStart, ':window_end' => $windowEnd]);
            $events = $entriesStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $work = fichador_work_segments($events, $workDate, (int) ($staffRow['break_is_paid'] ?? 0) === 1);

            $workedSegments = $work['segments'];
            $workedMinutes = 0;
            foreach ($workedSegments as [$from, $until]) {
                $workedMinutes += max(0, (int) floor(($until - $from) / 60));
            }
            $tolerance = max(0, min(240, (int) ($staffRow['schedule_tolerance'] ?? $defaultTolerance)));
            $firstIn = $work['first_in'];
            $lateMinutes = ($plannedStartTs !== null && $firstIn !== null)
                ? max(0, (int) floor(($firstIn - (int) $plannedStartTs) / 60) - $tolerance)
                : 0;
            $shiftStatus = (int) ($staffRow['approved_absence'] ?? 0) === 1
                ? 'absent'
                : (string) (($staffRow['shift_status'] ?? '') !== '' ? $staffRow['shift_status'] : 'planned');

            $summaryRows[] = [
                ':user_id' => $userId,
                ':work_date' => $workDate,
                ':planned_minutes' => $plannedMinutes,
                ':worked_minutes' => $workedMinutes,
                ':late_minutes' => $lateMinutes,
                ':extra_minutes' => max(0, $workedMinutes - $plannedMinutes),
                ':night_minutes' => fichador_night_minutes($workedSegments),
                ':is_incomplete' => $work['incomplete'] ? 1 : 0,
                ':shift_status' => $shiftStatus,
                ':closed_by' => ($closedBy ?? 0) > 0 ? $closedBy : null,
            ];
        }

        $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        $upsertSql = $driver === 'sqlite'
            ? 'INSERT INTO time_clock_daily_summary
               (user_id, work_date, planned_minutes, worked_minutes, late_minutes, extra_minutes, night_minutes, is_incomplete, shift_status, closed_by, closed_at)
               VALUES (:user_id, :work_date, :planned_minutes, :worked_minutes, :late_minutes, :extra_minutes, :night_minutes, :is_incomplete, :shift_status, :closed_by, CURRENT_TIMESTAMP)
               ON CONFLICT(user_id, work_date) DO UPDATE SET
                 planned_minutes = excluded.planned_minutes, worked_minutes = excluded.worked_minutes,
                 late_minutes = excluded.late_minutes, extra_minutes = excluded.extra_minutes,
                 night_minutes = excluded.night_minutes, is_incomplete = excluded.is_incomplete, shift_status = excluded.shift_status,
                 closed_by = excluded.closed_by, closed_at = CURRENT_TIMESTAMP'
            : 'INSERT INTO time_clock_daily_summary
               (user_id, work_date, planned_minutes, worked_minutes, late_minutes, extra_minutes, night_minutes, is_incomplete, shift_status, closed_by, closed_at)
               VALUES (:user_id, :work_date, :planned_minutes, :worked_minutes, :late_minutes, :extra_minutes, :night_minutes, :is_incomplete, :shift_status, :closed_by, CURRENT_TIMESTAMP)
               ON DUPLICATE KEY UPDATE
                 planned_minutes = VALUES(planned_minutes), worked_minutes = VALUES(worked_minutes),
                 late_minutes = VALUES(late_minutes), extra_minutes = VALUES(extra_minutes),
                 night_minutes = VALUES(night_minutes), is_incomplete = VALUES(is_incomplete), shift_status = VALUES(shift_status),
                 closed_by = VALUES(closed_by), closed_at = CURRENT_TIMESTAMP';

        $pdo->beginTransaction();
        $upsert = $pdo->prepare($upsertSql);
        foreach ($summaryRows as $params) {
            $upsert->execute($params);
        }
        $pdo->commit();

        return ['ok' => true, 'error' => null, 'meta' => ['work_date' => $workDate, 'rows' => count($summaryRows)]];
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('fichador_close_day error: ' . $exception->getMessage());
        return ['ok' => false, 'error' => 'No se pudo cerrar la jornada.'];
    }
}
