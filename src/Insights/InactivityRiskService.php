<?php
namespace App\Insights;

use App\Triggers\TriggerEngine;
use PDO;

final class InactivityRiskService
{
    public function __construct(private PDO $pdo)
    {
    }

    /**
     * @return array{processed:int,emitted:int,clients:int,prospects:int}
     */
    public function runCycle(int $limit = 200): array
    {
        $this->ensureTable();
        $engine = new TriggerEngine($this->pdo);
        $processed = 0;
        $emitted = 0;
        $clients = 0;
        $prospects = 0;

        foreach ($this->fetchClientCandidates($limit) as $row) {
            $processed++;
            $clients++;
            $entityId = (int) ($row['id'] ?? 0);
            if ($entityId <= 0) {
                continue;
            }
            $lastTouch = $this->resolveClientLastTouch($entityId, (string) ($row['created_at'] ?? ''));
            $days = $this->daysSince($lastTouch);
            $risk = $this->riskLevel($days);
            if ($risk === 'none') {
                $this->upsertSignal('client', $entityId, $risk, $days, $lastTouch, null);
                continue;
            }
            $prev = $this->getSignal('client', $entityId);
            $shouldEmit = $this->shouldEmit($prev, $risk, $days);
            $this->upsertSignal('client', $entityId, $risk, $days, $lastTouch, $shouldEmit ? date('Y-m-d H:i:s') : ($prev['last_emitted_at'] ?? null));
            if ($shouldEmit) {
                $clientContext = $this->buildClientContext($entityId);
                $engine->evaluate('on_client_inactivity_risk', [
                    'client_id' => $entityId,
                    'entity_id' => $entityId,
                    'entity_type' => 'client',
                    'risk_level' => $risk,
                    'days_inactive' => $days,
                    'last_touch_at' => $lastTouch,
                ] + $clientContext);
                $emitted++;
            }
        }

        foreach ($this->fetchProspectCandidates($limit) as $row) {
            $processed++;
            $prospects++;
            $entityId = (int) ($row['id'] ?? 0);
            if ($entityId <= 0) {
                continue;
            }
            $lastTouch = $this->resolveProspectLastTouch($entityId, (string) ($row['created_at'] ?? ''));
            $days = $this->daysSince($lastTouch);
            $risk = $this->riskLevel($days);
            if ($risk === 'none') {
                $this->upsertSignal('prospect', $entityId, $risk, $days, $lastTouch, null);
                continue;
            }
            $prev = $this->getSignal('prospect', $entityId);
            $shouldEmit = $this->shouldEmit($prev, $risk, $days);
            $this->upsertSignal('prospect', $entityId, $risk, $days, $lastTouch, $shouldEmit ? date('Y-m-d H:i:s') : ($prev['last_emitted_at'] ?? null));
            if ($shouldEmit) {
                $engine->evaluate('on_prospect_inactivity_risk', [
                    'prospect_id' => $entityId,
                    'entity_id' => $entityId,
                    'entity_type' => 'prospect',
                    'risk_level' => $risk,
                    'days_inactive' => $days,
                    'last_touch_at' => $lastTouch,
                ]);
                $emitted++;
            }
        }

        return ['processed' => $processed, 'emitted' => $emitted, 'clients' => $clients, 'prospects' => $prospects];
    }

    private function ensureTable(): void
    {
        $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'sqlite') {
            $this->pdo->exec("
                CREATE TABLE IF NOT EXISTS core_inactivity_risk_signals (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    entity_type TEXT NOT NULL,
                    entity_id INTEGER NOT NULL,
                    risk_level TEXT NOT NULL DEFAULT 'none',
                    days_inactive INTEGER NOT NULL DEFAULT 0,
                    last_touch_at DATETIME NULL,
                    last_emitted_at DATETIME NULL,
                    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    UNIQUE(entity_type, entity_id)
                )
            ");
            return;
        }
        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS core_inactivity_risk_signals (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                entity_type VARCHAR(30) NOT NULL,
                entity_id BIGINT UNSIGNED NOT NULL,
                risk_level VARCHAR(20) NOT NULL DEFAULT 'none',
                days_inactive INT UNSIGNED NOT NULL DEFAULT 0,
                last_touch_at DATETIME NULL,
                last_emitted_at DATETIME NULL,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_inactivity_entity (entity_type, entity_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    /** @return array<int,array<string,mixed>> */
    private function fetchClientCandidates(int $limit): array
    {
        $stmt = $this->pdo->prepare("SELECT id, created_at FROM clients WHERE lifecycle_stage = 'cliente' ORDER BY id DESC LIMIT :lim");
        $stmt->bindValue(':lim', max(10, min(5000, $limit)), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array<int,array<string,mixed>> */
    private function fetchProspectCandidates(int $limit): array
    {
        $stmt = $this->pdo->prepare("SELECT id, created_at, status FROM prospects WHERE COALESCE(status,'') <> 'convertido' ORDER BY id DESC LIMIT :lim");
        $stmt->bindValue(':lim', max(10, min(5000, $limit)), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    private function resolveClientLastTouch(int $clientId, string $createdAt): string
    {
        $candidates = [$createdAt];
        $queries = [
            "SELECT MAX(created_at) FROM crm_interactions WHERE client_id = :id",
            "SELECT MAX(created_at) FROM tasks WHERE client_id = :id",
            "SELECT MAX(created_at) FROM client_notes WHERE client_id = :id",
            "SELECT MAX(created_at) FROM core_audit_log WHERE resource_type = 'clientes' AND resource_id = :rid",
        ];
        foreach ($queries as $sql) {
            $stmt = $this->pdo->prepare($sql);
            if (str_contains($sql, ':rid')) {
                $stmt->execute([':rid' => (string) $clientId]);
            } else {
                $stmt->execute([':id' => $clientId]);
            }
            $val = trim((string) ($stmt->fetchColumn() ?: ''));
            if ($val !== '') {
                $candidates[] = $val;
            }
        }
        return $this->maxDateTime($candidates);
    }

    private function resolveProspectLastTouch(int $prospectId, string $createdAt): string
    {
        $candidates = [$createdAt];
        $queries = [
            "SELECT MAX(created_at) FROM crm_interactions WHERE prospect_id = :id",
            "SELECT MAX(created_at) FROM tasks WHERE prospect_id = :id",
            "SELECT MAX(created_at) FROM core_audit_log WHERE resource_type = 'prospectos' AND resource_id = :rid",
        ];
        foreach ($queries as $sql) {
            $stmt = $this->pdo->prepare($sql);
            if (str_contains($sql, ':rid')) {
                $stmt->execute([':rid' => (string) $prospectId]);
            } else {
                $stmt->execute([':id' => $prospectId]);
            }
            $val = trim((string) ($stmt->fetchColumn() ?: ''));
            if ($val !== '') {
                $candidates[] = $val;
            }
        }
        return $this->maxDateTime($candidates);
    }

    /** @return array<string,mixed> */
    private function buildClientContext(int $clientId): array
    {
        $context = [
            'name' => '',
            'client_name' => '',
            'email' => '',
            'client_email' => '',
            'client_type' => '',
            'lifecycle_stage' => '',
            'assigned_user_id' => 0,
            'assigned_user_name' => '',
            'assigned_user_email' => '',
        ];

        if ($clientId <= 0 || !$this->tableExists('clients')) {
            return $context;
        }

        try {
            $stmt = $this->pdo->prepare('SELECT id, name, email, client_type, lifecycle_stage FROM clients WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $clientId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $context['name'] = trim((string) ($row['name'] ?? ''));
            $context['client_name'] = trim((string) ($row['name'] ?? ''));
            $context['email'] = trim((string) ($row['email'] ?? ''));
            $context['client_email'] = trim((string) ($row['email'] ?? ''));
            $context['client_type'] = trim((string) ($row['client_type'] ?? ''));
            $context['lifecycle_stage'] = trim((string) ($row['lifecycle_stage'] ?? ''));
        } catch (\Throwable) {
        }

        $assignedUserId = $this->resolvePrimaryClientStaffUserId($clientId);
        if ($assignedUserId > 0) {
            $context['assigned_user_id'] = $assignedUserId;
            $user = $this->resolveUserSummary($assignedUserId);
            $context['assigned_user_name'] = $user['name'];
            $context['assigned_user_email'] = $user['email'];
        }

        return $context;
    }

    private function resolvePrimaryClientStaffUserId(int $clientId): int
    {
        if ($clientId <= 0 || !$this->tableExists('client_staff_assignments')) {
            return 0;
        }
        try {
            $stmt = $this->pdo->prepare('SELECT user_id FROM client_staff_assignments WHERE client_id = :client_id ORDER BY id ASC LIMIT 1');
            $stmt->execute([':client_id' => $clientId]);
            return (int) ($stmt->fetchColumn() ?: 0);
        } catch (\Throwable) {
            return 0;
        }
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
        } catch (\Throwable) {
            return ['name' => '', 'email' => ''];
        }
    }

    /** @param array<int,string> $candidates */
    private function maxDateTime(array $candidates): string
    {
        $maxTs = 0;
        $maxRaw = '';
        foreach ($candidates as $raw) {
            $ts = strtotime((string) $raw);
            if ($ts !== false && $ts > $maxTs) {
                $maxTs = $ts;
                $maxRaw = date('Y-m-d H:i:s', $ts);
            }
        }
        return $maxRaw !== '' ? $maxRaw : date('Y-m-d H:i:s');
    }

    private function daysSince(string $dateTime): int
    {
        $ts = strtotime($dateTime);
        if ($ts === false) {
            return 0;
        }
        return max(0, (int) floor((time() - $ts) / 86400));
    }

    private function riskLevel(int $days): string
    {
        if ($days >= 60) {
            return 'high';
        }
        if ($days >= 30) {
            return 'medium';
        }
        return 'none';
    }

    /** @return array<string,mixed>|null */
    private function getSignal(string $entityType, int $entityId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT risk_level, days_inactive, last_emitted_at FROM core_inactivity_risk_signals WHERE entity_type = :entity_type AND entity_id = :entity_id LIMIT 1');
        $stmt->execute([':entity_type' => $entityType, ':entity_id' => $entityId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    private function shouldEmit(?array $prev, string $risk, int $days): bool
    {
        if ($risk === 'none') {
            return false;
        }
        if (!$prev) {
            return true;
        }
        $prevRisk = strtolower(trim((string) ($prev['risk_level'] ?? 'none')));
        $prevDays = (int) ($prev['days_inactive'] ?? 0);
        if ($risk === 'high' && $prevRisk !== 'high') {
            return true;
        }
        if ($risk === 'medium' && $prevRisk === 'none') {
            return true;
        }
        return $days >= ($prevDays + 15);
    }

    private function upsertSignal(string $entityType, int $entityId, string $risk, int $days, string $lastTouchAt, ?string $lastEmittedAt): void
    {
        $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'sqlite') {
            $stmt = $this->pdo->prepare("
                INSERT INTO core_inactivity_risk_signals (entity_type, entity_id, risk_level, days_inactive, last_touch_at, last_emitted_at, updated_at)
                VALUES (:entity_type, :entity_id, :risk_level, :days_inactive, :last_touch_at, :last_emitted_at, CURRENT_TIMESTAMP)
                ON CONFLICT(entity_type, entity_id) DO UPDATE SET
                    risk_level = excluded.risk_level,
                    days_inactive = excluded.days_inactive,
                    last_touch_at = excluded.last_touch_at,
                    last_emitted_at = excluded.last_emitted_at,
                    updated_at = CURRENT_TIMESTAMP
            ");
            $stmt->execute([
                ':entity_type' => $entityType,
                ':entity_id' => $entityId,
                ':risk_level' => $risk,
                ':days_inactive' => $days,
                ':last_touch_at' => $lastTouchAt !== '' ? $lastTouchAt : null,
                ':last_emitted_at' => $lastEmittedAt,
            ]);
            return;
        }
        $stmt = $this->pdo->prepare("
            INSERT INTO core_inactivity_risk_signals (entity_type, entity_id, risk_level, days_inactive, last_touch_at, last_emitted_at, updated_at)
            VALUES (:entity_type, :entity_id, :risk_level, :days_inactive, :last_touch_at, :last_emitted_at, CURRENT_TIMESTAMP)
            ON DUPLICATE KEY UPDATE
                risk_level = VALUES(risk_level),
                days_inactive = VALUES(days_inactive),
                last_touch_at = VALUES(last_touch_at),
                last_emitted_at = VALUES(last_emitted_at),
                updated_at = CURRENT_TIMESTAMP
        ");
        $stmt->execute([
            ':entity_type' => $entityType,
            ':entity_id' => $entityId,
            ':risk_level' => $risk,
            ':days_inactive' => $days,
            ':last_touch_at' => $lastTouchAt !== '' ? $lastTouchAt : null,
            ':last_emitted_at' => $lastEmittedAt,
        ]);
    }

    private function tableExists(string $table): bool
    {
        $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'sqlite') {
            $stmt = $this->pdo->prepare("SELECT name FROM sqlite_master WHERE type = 'table' AND name = :name LIMIT 1");
            $stmt->execute([':name' => $table]);
            return (bool) $stmt->fetchColumn();
        }

        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :name');
        $stmt->execute([':name' => $table]);
        return ((int) $stmt->fetchColumn()) > 0;
    }
}
