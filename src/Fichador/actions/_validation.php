<?php

declare(strict_types=1);

function fichador_valid_date(string $value): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        return false;
    }

    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    $errors = DateTimeImmutable::getLastErrors();
    return $date instanceof DateTimeImmutable
        && ($errors === false || (((int) ($errors['warning_count'] ?? 0)) === 0 && ((int) ($errors['error_count'] ?? 0)) === 0))
        && $date->format('Y-m-d') === $value;
}

function fichador_valid_time(string $value): bool
{
    return preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $value) === 1;
}

function fichador_valid_absence_range(string $startDate, string $endDate, string $startTime, string $endTime): bool
{
    if (!fichador_valid_date($startDate) || !fichador_valid_date($endDate) || $startDate > $endDate) {
        return false;
    }
    if ($startTime === '' && $endTime === '') {
        return true;
    }
    if (!fichador_valid_time($startTime) || !fichador_valid_time($endTime)) {
        return false;
    }
    return $startDate . ' ' . $startTime < $endDate . ' ' . $endTime;
}

/** @return array<int, array{0:string,1:string}>|null */
function fichador_parse_schedule_intervals(string $raw): ?array
{
    $raw = trim($raw);
    if ($raw === '') {
        return [];
    }
    $lines = preg_split('/\R/', $raw) ?: [];
    if (count($lines) > 8) {
        return null;
    }
    $intervals = [];
    $previousEnd = null;
    $firstStart = null;
    foreach ($lines as $line) {
        if (preg_match('/^\s*((?:[01]\d|2[0-3]):[0-5]\d)\s*-\s*((?:[01]\d|2[0-3]):[0-5]\d)\s*$/', $line, $match) !== 1) {
            return null;
        }
        $start = strtotime('2000-01-01 ' . $match[1] . ':00');
        if ($start === false) {
            return null;
        }
        while ($previousEnd !== null && $start < $previousEnd) {
            $start = strtotime('+1 day', $start);
            if ($start === false) {
                return null;
            }
        }
        $end = strtotime(date('Y-m-d', $start) . ' ' . $match[2] . ':00');
        if ($end === false) {
            return null;
        }
        if ($end <= $start) {
            $end = strtotime('+1 day', $end);
        }
        $firstStart ??= $start;
        if ($end === false || $end - $firstStart > 86400 || $start < ($previousEnd ?? 0)) {
            return null;
        }
        $intervals[] = [$match[1], $match[2]];
        $previousEnd = $end;
    }
    return $intervals;
}

function fichador_valid_geo_point(?float $latitude, ?float $longitude, ?float $accuracy): bool
{
    if (($latitude === null) !== ($longitude === null)) {
        return false;
    }
    if ($latitude !== null && ($latitude < -90.0 || $latitude > 90.0)) {
        return false;
    }
    if ($longitude !== null && ($longitude < -180.0 || $longitude > 180.0)) {
        return false;
    }
    return $accuracy === null || $accuracy >= 0.0;
}

function fichador_record_exists(PDO $pdo, string $table, int $id): bool
{
    $allowedTables = ['users', 'time_clock_schedules', 'time_clock_staff', 'time_clock_absences'];
    if ($id <= 0 || !in_array($table, $allowedTables, true)) {
        return false;
    }

    $stmt = $pdo->prepare('SELECT 1 FROM ' . $table . ' WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    return $stmt->fetchColumn() !== false;
}
