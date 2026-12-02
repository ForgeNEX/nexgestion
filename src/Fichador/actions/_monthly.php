<?php

declare(strict_types=1);

require_once __DIR__ . '/_validation.php';

/** @return array{total:int,incomplete:int,source_hash:string,days:int} */
function fichador_month_basis(PDO $pdo, int $userId, string $month): array
{
    if ($userId <= 0 || preg_match('/^\d{4}-(?:0[1-9]|1[0-2])$/', $month) !== 1) {
        throw new InvalidArgumentException('Mes o empleado inválido.');
    }
    $start = $month . '-01';
    $end = (new DateTimeImmutable($start))->modify('+1 month')->format('Y-m-d');
    $stmt = $pdo->prepare('SELECT work_date, worked_minutes, is_incomplete, closed_at FROM time_clock_daily_summary WHERE user_id = :user_id AND work_date >= :start AND work_date < :end ORDER BY work_date');
    $stmt->execute([':user_id' => $userId, ':start' => $start, ':end' => $end]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $entryStmt = $pdo->prepare("SELECT DISTINCT DATE(clocked_at) FROM time_clock_entries WHERE user_id = :user_id AND clock_type = 'in' AND clocked_at >= :start AND clocked_at < :end");
    $entryStmt->execute([':user_id' => $userId, ':start' => $start, ':end' => $end]);
    $closedDates = array_column($rows, 'work_date');
    $unclosed = array_diff($entryStmt->fetchAll(PDO::FETCH_COLUMN) ?: [], $closedDates);
    $lastEntryStmt = $pdo->prepare('SELECT MAX(id) FROM time_clock_entries WHERE user_id = :user_id AND clocked_at >= :start AND clocked_at < :end');
    $lastEntryStmt->execute([':user_id' => $userId, ':start' => $start, ':end' => $end]);
    $lastEntryId = (int) ($lastEntryStmt->fetchColumn() ?: 0);
    $total = 0;
    $incomplete = count($unclosed);
    foreach ($rows as $row) {
        $total += max(0, (int) $row['worked_minutes']);
        $incomplete += (int) $row['is_incomplete'];
    }
    return ['total' => $total, 'incomplete' => $incomplete, 'source_hash' => hash('sha256', json_encode([$rows, $lastEntryId], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)), 'days' => count($rows)];
}
