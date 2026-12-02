<?php
/**
 * Copyright (c) 2026 ForgeNEX
 */

declare(strict_types=1);

namespace App\Insights;

use PDO;
use Throwable;

final class HealthService
{
    public function __construct(private PDO $pdo) {}

    public function calculate(int $clientId): int
    {
        $clientId = max(0, $clientId);
        if ($clientId <= 0) {
            return 0;
        }

        $audit = $this->getAuditScore($clientId);
        $task = $this->getTaskScore($clientId);
        $note = $this->getNoteScore($clientId);

        $score = (int) round(($audit * 0.40) + ($task * 0.35) + ($note * 0.25));
        return max(0, min(100, $score));
    }

    public function refreshClient(int $clientId): array
    {
        $clientId = max(0, $clientId);
        if ($clientId <= 0) {
            return ['ok' => false, 'error' => 'client_id inválido'];
        }

        $audit = $this->getAuditScore($clientId);
        $task = $this->getTaskScore($clientId);
        $note = $this->getNoteScore($clientId);
        $score = (int) round(($audit * 0.40) + ($task * 0.35) + ($note * 0.25));
        $score = max(0, min(100, $score));

        $this->upsertSnapshot($clientId, $score, $audit, $task, $note);

        return [
            'ok' => true,
            'client_id' => $clientId,
            'score' => $score,
            'audit_score' => $audit,
            'task_score' => $task,
            'note_score' => $note,
        ];
    }

    public function refreshBatch(int $limit = 30): array
    {
        $limit = max(1, min(300, $limit));
        $lastId = $this->loadCursor();
        $ids = $this->loadClientIdsAfter($lastId, $limit);
        if ($ids === []) {
            $lastId = 0;
            $ids = $this->loadClientIdsAfter(0, $limit);
        }

        $processed = 0;
        $lastProcessed = $lastId;
        foreach ($ids as $id) {
            $id = max(0, (int) $id);
            if ($id <= 0) {
                continue;
            }
            $this->refreshClient($id);
            $processed++;
            $lastProcessed = $id;
        }

        if ($processed > 0) {
            $this->saveCursor($lastProcessed);
        }

        return [
            'ok' => true,
            'processed' => $processed,
            'limit' => $limit,
            'last_client_id' => $lastProcessed,
        ];
    }

    private function loadClientIdsAfter(int $lastId, int $limit): array
    {
        try {
            $stmt = $this->pdo->prepare('SELECT id FROM clients WHERE id > :last_id ORDER BY id ASC LIMIT :lim');
            $stmt->bindValue(':last_id', max(0, $lastId), PDO::PARAM_INT);
            $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
            $stmt->execute();
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $ids = [];
            foreach ($rows as $row) {
                $ids[] = (int) ($row['id'] ?? 0);
            }
            return $ids;
        } catch (Throwable) {
            return [];
        }
    }

    private function getAuditScore(int $clientId): int
    {
        try {
            $stmt = $this->pdo->prepare('SELECT last_login_at FROM client_portal_accounts WHERE client_id = :client_id LIMIT 1');
            $stmt->execute([':client_id' => $clientId]);
            $lastLogin = trim((string) ($stmt->fetchColumn() ?: ''));
            if ($lastLogin === '') {
                return 30;
            }
            $ts = strtotime($lastLogin);
            if ($ts === false) {
                return 30;
            }
            $days = (int) floor((time() - $ts) / 86400);
            if ($days <= 7) {
                return 100;
            }
            if ($days <= 30) {
                return 70;
            }
            if ($days <= 90) {
                return 40;
            }
            return 10;
        } catch (Throwable) {
            return 30;
        }
    }

    private function getTaskScore(int $clientId): int
    {
        try {
            $driver = strtolower((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
            if ($driver === 'sqlite') {
                $sql = "
                    SELECT
                        COUNT(*) AS total,
                        SUM(CASE WHEN LOWER(COALESCE(status, '')) IN ('realizada', 'completada', 'done', 'closed') THEN 1 ELSE 0 END) AS done_count
                    FROM tasks
                    WHERE client_id = :client_id
                      AND COALESCE(updated_at, created_at) >= datetime('now', '-30 days')
                ";
            } else {
                $sql = "
                    SELECT
                        COUNT(*) AS total,
                        SUM(CASE WHEN LOWER(COALESCE(status, '')) IN ('realizada', 'completada', 'done', 'closed') THEN 1 ELSE 0 END) AS done_count
                    FROM tasks
                    WHERE client_id = :client_id
                      AND COALESCE(updated_at, created_at) >= (NOW() - INTERVAL 30 DAY)
                ";
            }
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([':client_id' => $clientId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $total = (int) ($row['total'] ?? 0);
            $done = (int) ($row['done_count'] ?? 0);
            if ($total <= 0) {
                return 50;
            }
            $ratio = (int) round(($done / max(1, $total)) * 100);
            return max(0, min(100, $ratio));
        } catch (Throwable) {
            return 50;
        }
    }

    private function getNoteScore(int $clientId): int
    {
        try {
            $driver = strtolower((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
            if ($driver === 'sqlite') {
                $sql = "SELECT COUNT(*) FROM client_notes WHERE client_id = :client_id AND created_at >= datetime('now', '-30 days')";
            } else {
                $sql = "SELECT COUNT(*) FROM client_notes WHERE client_id = :client_id AND created_at >= (NOW() - INTERVAL 30 DAY)";
            }
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([':client_id' => $clientId]);
            $count = (int) ($stmt->fetchColumn() ?: 0);
            if ($count >= 8) {
                return 100;
            }
            if ($count >= 4) {
                return 75;
            }
            if ($count >= 1) {
                return 55;
            }
            return 20;
        } catch (Throwable) {
            return 20;
        }
    }

    private function upsertSnapshot(int $clientId, int $score, int $audit, int $task, int $note): void
    {
        $driver = strtolower((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        if ($driver === 'sqlite') {
            $stmt = $this->pdo->prepare("
                INSERT INTO client_health_snapshots (client_id, score, audit_score, task_score, note_score, calculated_at, updated_at)
                VALUES (:client_id, :score, :audit_score, :task_score, :note_score, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                ON CONFLICT(client_id) DO UPDATE SET
                    score = excluded.score,
                    audit_score = excluded.audit_score,
                    task_score = excluded.task_score,
                    note_score = excluded.note_score,
                    calculated_at = CURRENT_TIMESTAMP,
                    updated_at = CURRENT_TIMESTAMP
            ");
        } else {
            $stmt = $this->pdo->prepare("
                INSERT INTO client_health_snapshots (client_id, score, audit_score, task_score, note_score, calculated_at, updated_at)
                VALUES (:client_id, :score, :audit_score, :task_score, :note_score, NOW(), NOW())
                ON DUPLICATE KEY UPDATE
                    score = VALUES(score),
                    audit_score = VALUES(audit_score),
                    task_score = VALUES(task_score),
                    note_score = VALUES(note_score),
                    calculated_at = NOW(),
                    updated_at = NOW()
            ");
        }
        $stmt->execute([
            ':client_id' => $clientId,
            ':score' => $score,
            ':audit_score' => $audit,
            ':task_score' => $task,
            ':note_score' => $note,
        ]);
    }

    private function loadCursor(): int
    {
        try {
            $stmt = $this->pdo->prepare("SELECT `value` FROM settings WHERE `key` = :k LIMIT 1");
            $stmt->execute([':k' => 'health_snapshot_last_client_id']);
            return max(0, (int) ($stmt->fetchColumn() ?: 0));
        } catch (Throwable) {
            return 0;
        }
    }

    private function saveCursor(int $clientId): void
    {
        $driver = strtolower((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        if ($driver === 'sqlite') {
            $stmt = $this->pdo->prepare("
                INSERT INTO settings (`key`, `value`) VALUES (:k, :v)
                ON CONFLICT(`key`) DO UPDATE SET `value` = excluded.`value`
            ");
        } else {
            $stmt = $this->pdo->prepare("
                INSERT INTO settings (`key`, `value`) VALUES (:k, :v)
                ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)
            ");
        }
        $stmt->execute([':k' => 'health_snapshot_last_client_id', ':v' => (string) max(0, $clientId)]);
    }
}
