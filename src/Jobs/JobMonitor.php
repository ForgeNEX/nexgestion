<?php
/**
 * Copyright (c) 2026 ForgeNEX
 */

declare(strict_types=1);

namespace App\Jobs;

use PDO;
use Throwable;

final class JobMonitor
{
    public function __construct(private PDO $pdo) {}

    public function captureSnapshot(string $queue = 'default', int $processedCycle = 0): array
    {
        $queue = strtolower(trim($queue));
        if ($queue === '') {
            $queue = 'default';
        }
        $processedCycle = max(0, $processedCycle);

        $pending = $this->countPending($queue);
        $failed = $this->countFailed($queue);
        $oldestAge = $this->oldestPendingAgeSeconds($queue);

        $this->insertSnapshot($queue, $pending, $failed, $processedCycle, $oldestAge);

        return [
            'queue' => $queue,
            'pending_jobs' => $pending,
            'failed_jobs' => $failed,
            'processed_jobs_cycle' => $processedCycle,
            'oldest_pending_age_seconds' => $oldestAge,
        ];
    }

    private function countPending(string $queue): int
    {
        try {
            $stmt = $this->pdo->prepare("
                SELECT COUNT(*)
                FROM jobs
                WHERE queue = :queue
                  AND reserved_at IS NULL
                  AND failed_at IS NULL
                  AND available_at <= CURRENT_TIMESTAMP
            ");
            $stmt->execute([':queue' => $queue]);
            return max(0, (int) ($stmt->fetchColumn() ?: 0));
        } catch (Throwable) {
            return 0;
        }
    }

    private function countFailed(string $queue): int
    {
        try {
            $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM failed_jobs WHERE queue = :queue");
            $stmt->execute([':queue' => $queue]);
            return max(0, (int) ($stmt->fetchColumn() ?: 0));
        } catch (Throwable) {
            return 0;
        }
    }

    private function oldestPendingAgeSeconds(string $queue): int
    {
        try {
            $stmt = $this->pdo->prepare("
                SELECT available_at
                FROM jobs
                WHERE queue = :queue
                  AND reserved_at IS NULL
                  AND failed_at IS NULL
                  AND available_at <= CURRENT_TIMESTAMP
                ORDER BY available_at ASC
                LIMIT 1
            ");
            $stmt->execute([':queue' => $queue]);
            $oldest = trim((string) ($stmt->fetchColumn() ?: ''));
            if ($oldest === '') {
                return 0;
            }
            $ts = strtotime($oldest);
            if ($ts === false) {
                return 0;
            }
            return max(0, time() - $ts);
        } catch (Throwable) {
            return 0;
        }
    }

    private function insertSnapshot(string $queue, int $pending, int $failed, int $processed, int $oldestAge): void
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO job_monitor_snapshots
            (queue, pending_jobs, failed_jobs, processed_jobs_cycle, oldest_pending_age_seconds, created_at)
            VALUES (:queue, :pending_jobs, :failed_jobs, :processed_jobs_cycle, :oldest_pending_age_seconds, CURRENT_TIMESTAMP)
        ");
        $stmt->execute([
            ':queue' => $queue,
            ':pending_jobs' => max(0, $pending),
            ':failed_jobs' => max(0, $failed),
            ':processed_jobs_cycle' => max(0, $processed),
            ':oldest_pending_age_seconds' => max(0, $oldestAge),
        ]);
    }
}
