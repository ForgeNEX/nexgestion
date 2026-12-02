<?php

declare(strict_types=1);

/** @return array{start:string,end:string,days:array<string,int>,worked:int,absent:int,mixed:int} */
function fichador_report_heatmap(PDO $pdo, int $userId, string $startMonth): array
{
    $start = DateTimeImmutable::createFromFormat('!Y-m', $startMonth);
    if ($userId <= 0 || !$start || $start->format('Y-m') !== $startMonth) {
        throw new InvalidArgumentException('Mes de inicio inválido.');
    }
    $end = $start->modify('+6 months');
    $from = $start->format('Y-m-d');
    $until = $end->format('Y-m-d');
    $days = [];

    $worked = $pdo->prepare('SELECT work_date FROM time_clock_daily_summary WHERE user_id = :user_id AND work_date >= :from AND work_date < :until AND worked_minutes > 0');
    $worked->execute([':user_id' => $userId, ':from' => $from, ':until' => $until]);
    foreach ($worked->fetchAll(PDO::FETCH_COLUMN) as $day) {
        $days[(string) $day] = 1;
    }

    // Una entrada reciente puede no tener todavía cierre diario.
    $entries = $pdo->prepare("SELECT DISTINCT substr(clocked_at, 1, 10) FROM time_clock_entries WHERE user_id = :user_id AND clock_type = 'in' AND clocked_at >= :from AND clocked_at < :until");
    $entries->execute([':user_id' => $userId, ':from' => $from, ':until' => $until]);
    foreach ($entries->fetchAll(PDO::FETCH_COLUMN) as $day) {
        $days[(string) $day] = 1;
    }

    $absences = $pdo->prepare("SELECT start_date, end_date, status FROM time_clock_absences WHERE user_id = :user_id AND status IN ('pending', 'approved') AND end_date >= :from AND start_date < :until");
    $absences->execute([':user_id' => $userId, ':from' => $from, ':until' => $until]);
    foreach ($absences->fetchAll(PDO::FETCH_ASSOC) as $absence) {
        $day = max((string) $absence['start_date'], $from);
        $last = min((string) $absence['end_date'], $end->modify('-1 day')->format('Y-m-d'));
        $absenceValue = (string) $absence['status'] === 'approved' ? 3 : 2;
        while ($day <= $last) {
            $existing = $days[$day] ?? 0;
            $days[$day] = $existing === 1 || $existing === 4 ? 4 : max($existing, $absenceValue);
            $day = (new DateTimeImmutable($day))->modify('+1 day')->format('Y-m-d');
        }
    }

    ksort($days);
    return [
        'start' => $from,
        'end' => $end->modify('-1 day')->format('Y-m-d'),
        'days' => $days,
        'worked' => count(array_filter($days, static fn (int $value): bool => $value === 1 || $value === 4)),
        'absent' => count(array_filter($days, static fn (int $value): bool => $value === 2 || $value === 3 || $value === 4)),
        'mixed' => count(array_filter($days, static fn (int $value): bool => $value === 4)),
    ];
}
