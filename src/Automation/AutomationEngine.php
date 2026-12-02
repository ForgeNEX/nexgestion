<?php
/**
 * Copyright (c) 2026 ForgeNEX
 */

declare(strict_types=1);

namespace App\Automation;

use App\Triggers\TriggerEngine;
use PDO;
use Throwable;

final class AutomationEngine
{
    private const DEFAULT_COOLDOWN_MINUTES = 120;
    /** @var array<string, bool> */
    private array $columnExistsCache = [];

    public function __construct(private PDO $pdo) {}

    public function runCycle(): array
    {
        $emitted = 0;
        $signals = 0;

        foreach ($this->collectSignals() as $signal) {
            $signals++;
            if ($this->emitEvent(
                (string) ($signal['event'] ?? ''),
                (array) ($signal['context'] ?? []),
                (int) ($signal['cooldown_minutes'] ?? self::DEFAULT_COOLDOWN_MINUTES)
            )) {
                $emitted++;
            }
        }

        return [
            'signals' => $signals,
            'emitted' => $emitted,
        ];
    }

    /**
     * @return array<int, array{event:string, context:array<string,mixed>, cooldown_minutes:int}>
     */
    private function collectSignals(): array
    {
        $signals = [];
        $driver = strtolower((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME));

        // 1) Tareas vencidas sin completar
        try {
            $stmt = $this->pdo->query("
                SELECT id, title, due_at, client_id, prospect_id, created_by_user_id
                FROM tasks
                WHERE due_at IS NOT NULL
                  AND due_at < CURRENT_TIMESTAMP
                  AND LOWER(COALESCE(status, '')) NOT IN ('completada', 'realizada')
                ORDER BY due_at ASC
                LIMIT 300
            ");
            $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
            foreach ($rows as $row) {
                $taskId = (int) ($row['id'] ?? 0);
                if ($taskId <= 0) {
                    continue;
                }
                $taskContext = $this->buildTaskAutomationContext($row);
                $taskContext['attention_key'] = $this->buildTaskAttentionKey($row);
                $taskContext['attention_entity_type'] = 'task';
                $taskContext['attention_entity_id'] = $taskId;
                $signals[] = [
                    'event' => 'task.overdue',
                    // Una tarea vencida sigue necesitando visibilidad, pero no
                    // debe convertirse en un aviso cada pocas horas. Cada tarea
                    // se vuelve a notificar como máximo una vez por día.
                    'cooldown_minutes' => 1440,
                    'context' => $taskContext,
                ];
            }
        } catch (Throwable $e) {
        }

        // 2) Leads sin actividad reciente
        try {
            $hasUpdatedAt = $this->columnExists('prospects', 'updated_at');
            $touchSelect = $hasUpdatedAt ? 'p.updated_at' : 'NULL AS updated_at';
            $touchExpr = $hasUpdatedAt ? 'COALESCE(p.updated_at, p.created_at)' : 'p.created_at';
            $sql = $driver === 'sqlite'
                ? "
                    SELECT p.id, p.name, p.email, p.created_at, {$touchSelect}
                    FROM prospects p
                    WHERE p.converted_client_id IS NULL
                      AND DATETIME({$touchExpr}) <= DATETIME('now', '-72 hours')
                    ORDER BY {$touchExpr} ASC
                    LIMIT 300
                "
                : "
                    SELECT p.id, p.name, p.email, p.created_at, {$touchSelect}
                    FROM prospects p
                    WHERE p.converted_client_id IS NULL
                      AND {$touchExpr} <= DATE_SUB(NOW(), INTERVAL 72 HOUR)
                    ORDER BY {$touchExpr} ASC
                    LIMIT 300
                ";
            $stmt = $this->pdo->query($sql);
            $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
            foreach ($rows as $row) {
                $prospectId = (int) ($row['id'] ?? 0);
                if ($prospectId <= 0) {
                    continue;
                }
                $recommended = $this->buildProspectRecommendation($prospectId);
                $touchAt = trim((string) ($row['updated_at'] ?? ''));
                if ($touchAt === '') {
                    $touchAt = trim((string) ($row['created_at'] ?? ''));
                }
                $signals[] = [
                    'event' => 'prospect.inactive_72h',
                    'cooldown_minutes' => 360,
                    'context' => [
                        'prospect' => $row,
                        'prospect_id' => $prospectId,
                        'prospect_name' => (string) ($row['name'] ?? 'Lead'),
                        'recommended_action' => $recommended,
                        'attention_key' => $this->buildProspectAttentionKey($prospectId, $touchAt),
                        'attention_entity_type' => 'prospect',
                        'attention_entity_id' => $prospectId,
                    ],
                ];
            }
        } catch (Throwable $e) {
        }

        return $signals;
    }

    /** @param array<string,mixed> $row */
    private function buildTaskAttentionKey(array $row): string
    {
        $taskId = (int) ($row['id'] ?? 0);
        $dueAt = trim((string) ($row['due_at'] ?? ''));
        return 'task.overdue:' . $taskId . ':' . hash('sha256', $dueAt !== '' ? $dueAt : 'no-due-date');
    }

    private function buildProspectAttentionKey(int $prospectId, string $touchAt): string
    {
        return 'prospect.inactive_72h:' . $prospectId . ':' . hash('sha256', $touchAt !== '' ? $touchAt : 'unknown-touch');
    }

    private function columnExists(string $table, string $column): bool
    {
        $cacheKey = strtolower(trim($table)) . '.' . strtolower(trim($column));
        if ($cacheKey === '.') {
            return false;
        }
        if (array_key_exists($cacheKey, $this->columnExistsCache)) {
            return $this->columnExistsCache[$cacheKey];
        }

        try {
            $driver = strtolower((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
            if ($driver === 'sqlite') {
                $stmt = $this->pdo->prepare("PRAGMA table_info(`{$table}`)");
                $stmt->execute();
                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
                foreach ($rows as $row) {
                    if (strtolower((string) ($row['name'] ?? '')) === strtolower($column)) {
                        return $this->columnExistsCache[$cacheKey] = true;
                    }
                }
                return $this->columnExistsCache[$cacheKey] = false;
            }

            $stmt = $this->pdo->prepare("
                SELECT COUNT(*)
                FROM information_schema.columns
                WHERE table_schema = DATABASE()
                  AND table_name = :table_name
                  AND column_name = :column_name
            ");
            $stmt->execute([
                ':table_name' => $table,
                ':column_name' => $column,
            ]);
            return $this->columnExistsCache[$cacheKey] = ((int) $stmt->fetchColumn()) > 0;
        } catch (Throwable) {
            return $this->columnExistsCache[$cacheKey] = false;
        }
    }

    /** @param array<string,mixed> $row */
    private function buildTaskAutomationContext(array $row): array
    {
        $taskId = (int) ($row['id'] ?? 0);
        $clientId = (int) ($row['client_id'] ?? 0);
        $prospectId = (int) ($row['prospect_id'] ?? 0);
        $assignedUserId = $this->resolveTaskAssignedUserId($taskId, (int) ($row['created_by_user_id'] ?? 0));
        $assignedUser = $this->resolveUserSummary($assignedUserId);
        $client = $this->resolveClientSummary($clientId);
        $prospect = $this->resolveProspectSummary($prospectId);

        return [
            'task' => $row,
            'task_id' => $taskId,
            'title' => (string) ($row['title'] ?? 'Tarea vencida'),
            'due_at' => (string) ($row['due_at'] ?? ''),
            'client_id' => $clientId,
            'prospect_id' => $prospectId,
            'assigned_user_id' => $assignedUserId,
            'assigned_user_name' => (string) ($assignedUser['name'] ?? ''),
            'assigned_user_email' => (string) ($assignedUser['email'] ?? ''),
            'client_name' => (string) ($client['name'] ?? ''),
            'client_email' => (string) ($client['email'] ?? ''),
            'prospect_name' => (string) ($prospect['name'] ?? ''),
            'prospect_email' => (string) ($prospect['email'] ?? ''),
            'client' => $client,
            'prospect' => $prospect,
        ];
    }

    private function resolveTaskAssignedUserId(int $taskId, int $fallbackUserId): int
    {
        if ($taskId > 0 && $this->tableExists('task_assignments')) {
            try {
                $stmt = $this->pdo->prepare('SELECT user_id FROM task_assignments WHERE task_id = :task_id ORDER BY id ASC LIMIT 1');
                $stmt->execute([':task_id' => $taskId]);
                $userId = (int) ($stmt->fetchColumn() ?: 0);
                if ($userId > 0) {
                    return $userId;
                }
            } catch (Throwable) {
            }
        }
        return max(0, $fallbackUserId);
    }

    /** @return array{name:string,email:string} */
    private function resolveUserSummary(int $userId): array
    {
        if ($userId <= 0 || !$this->tableExists('users')) {
            return ['name' => '', 'email' => ''];
        }
        try {
            $stmt = $this->pdo->prepare("SELECT COALESCE(name, CONCAT(first_name, ' ', last_name), email, username, '') AS display_name, email FROM users WHERE id = :id LIMIT 1");
            $stmt->execute([':id' => $userId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            return [
                'name' => trim((string) ($row['display_name'] ?? '')),
                'email' => trim((string) ($row['email'] ?? '')),
            ];
        } catch (Throwable) {
            return ['name' => '', 'email' => ''];
        }
    }

    /** @return array<string,mixed> */
    private function resolveClientSummary(int $clientId): array
    {
        if ($clientId <= 0 || !$this->tableExists('clients')) {
            return [];
        }
        try {
            $stmt = $this->pdo->prepare('SELECT id, name, email FROM clients WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $clientId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return is_array($row) ? $row : [];
        } catch (Throwable) {
            return [];
        }
    }

    /** @return array<string,mixed> */
    private function resolveProspectSummary(int $prospectId): array
    {
        if ($prospectId <= 0 || !$this->tableExists('prospects')) {
            return [];
        }
        try {
            $stmt = $this->pdo->prepare('SELECT id, name, email FROM prospects WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $prospectId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return is_array($row) ? $row : [];
        } catch (Throwable) {
            return [];
        }
    }

    private function tableExists(string $table): bool
    {
        $table = strtolower(trim($table));
        if ($table === '') {
            return false;
        }
        try {
            $driver = strtolower((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
            if ($driver === 'sqlite') {
                $stmt = $this->pdo->prepare("SELECT name FROM sqlite_master WHERE type = 'table' AND name = :name LIMIT 1");
                $stmt->execute([':name' => $table]);
                return (bool) $stmt->fetchColumn();
            }
            $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :name');
            $stmt->execute([':name' => $table]);
            return ((int) $stmt->fetchColumn()) > 0;
        } catch (Throwable) {
            return false;
        }
    }

    public function emitEvent(string $event, array $context = [], int $cooldownMinutes = self::DEFAULT_COOLDOWN_MINUTES): bool
    {
        $event = strtolower(trim($event));
        if ($event === '') {
            return false;
        }
        $cooldownMinutes = max(1, $cooldownMinutes);

        $fingerprint = $this->buildFingerprint($event, $context);
        $lockKey = 'evt:' . $fingerprint;

        if (!$this->acquireLock($lockKey, $cooldownMinutes)) {
            return false;
        }

        $eventId = $this->storeEvent($event, $context, $fingerprint);
        $context['event_id'] = $eventId;
        $context['event'] = $event;
        $context['fingerprint'] = $fingerprint;

        $triggerEngine = new TriggerEngine($this->pdo);
        $triggerEngine->evaluate($event, $context);

        return true;
    }

    private function buildFingerprint(string $event, array $context): string
    {
        $entityKeys = ['task_id', 'ticket_id', 'client_id', 'prospect_id', 'id'];
        $entity = '';
        foreach ($entityKeys as $k) {
            $v = $context[$k] ?? null;
            if (is_scalar($v) && (int) $v > 0) {
                $entity = $k . ':' . (int) $v;
                break;
            }
        }
        if ($entity === '' && isset($context['task']) && is_array($context['task'])) {
            $id = (int) (($context['task']['id'] ?? 0));
            if ($id > 0) {
                $entity = 'task_id:' . $id;
            }
        }
        if ($entity === '' && isset($context['prospect']) && is_array($context['prospect'])) {
            $id = (int) (($context['prospect']['id'] ?? 0));
            if ($id > 0) {
                $entity = 'prospect_id:' . $id;
            }
        }
        return hash('sha256', $event . '|' . $entity);
    }

    private function acquireLock(string $lockKey, int $cooldownMinutes): bool
    {
        $driver = strtolower((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        if ($driver === 'sqlite') {
            $stmt = $this->pdo->prepare("
                INSERT INTO automation_event_locks (lock_key, expires_at, updated_at)
                VALUES (:lock_key, DATETIME('now', :ttl), CURRENT_TIMESTAMP)
                ON CONFLICT(lock_key) DO UPDATE SET
                    expires_at = CASE
                        WHEN automation_event_locks.expires_at <= CURRENT_TIMESTAMP THEN DATETIME('now', :ttl)
                        ELSE automation_event_locks.expires_at
                    END,
                    updated_at = CURRENT_TIMESTAMP
                WHERE automation_event_locks.expires_at <= CURRENT_TIMESTAMP
            ");
            $stmt->execute([
                ':lock_key' => $lockKey,
                ':ttl' => '+' . $cooldownMinutes . ' minutes',
            ]);
            return $stmt->rowCount() > 0;
        }

        try {
            // INSERT IGNORE distingue una inserción de un duplicado sin depender
            // de CLIENT_FOUND_ROWS, que hacía ambiguo ON DUPLICATE KEY UPDATE.
            $insert = $this->pdo->prepare("
                INSERT IGNORE INTO automation_event_locks (lock_key, expires_at, updated_at)
                VALUES (:lock_key, DATE_ADD(NOW(), INTERVAL :ttl MINUTE), NOW())
            ");
            $insert->execute([
                ':lock_key' => $lockKey,
                ':ttl' => $cooldownMinutes,
            ]);
            if ($insert->rowCount() > 0) {
                return true;
            }

            // Un lock ya existente solo puede volver a disparar una vez haya
            // vencido. La condición en el UPDATE mantiene la operación atómica.
            $renew = $this->pdo->prepare("
                UPDATE automation_event_locks
                SET expires_at = DATE_ADD(NOW(), INTERVAL :ttl MINUTE),
                    updated_at = NOW()
                WHERE lock_key = :lock_key
                  AND expires_at <= NOW()
            ");
            $renew->execute([
                ':lock_key' => $lockKey,
                ':ttl' => $cooldownMinutes,
            ]);
            return $renew->rowCount() > 0;
        } catch (Throwable) {
            // Sin lock persistente no se deben repetir alertas operativas.
            return false;
        }
    }

    private function storeEvent(string $event, array $context, string $fingerprint): int
    {
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO automation_events (event_name, payload_json, fingerprint, status, created_at)
                VALUES (:event_name, :payload_json, :fingerprint, 'processed', CURRENT_TIMESTAMP)
            ");
            $stmt->execute([
                ':event_name' => $event,
                ':payload_json' => json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ':fingerprint' => $fingerprint,
            ]);
            return (int) $this->pdo->lastInsertId();
        } catch (Throwable $e) {
            return 0;
        }
    }

    private function buildProspectRecommendation(int $prospectId): string
    {
        return 'Realizar llamada de seguimiento y registrar nota del resultado.';
    }
}
