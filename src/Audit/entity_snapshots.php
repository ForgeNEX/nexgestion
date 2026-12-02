<?php

function entity_snapshots_ensure_table(PDO $pdo): void
{
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'sqlite') {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS core_entity_snapshots (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                entity_type TEXT NOT NULL,
                entity_id INTEGER NOT NULL,
                operation TEXT NOT NULL DEFAULT 'before_update',
                actor_user_id INTEGER NULL,
                actor_label TEXT NULL,
                payload_json TEXT NOT NULL,
                diff_json TEXT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            )
        ");
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_core_entity_snapshots_entity ON core_entity_snapshots(entity_type, entity_id, created_at DESC)');
        return;
    }

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS core_entity_snapshots (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            entity_type VARCHAR(80) NOT NULL,
            entity_id BIGINT UNSIGNED NOT NULL,
            operation VARCHAR(40) NOT NULL DEFAULT 'before_update',
            actor_user_id BIGINT UNSIGNED NULL,
            actor_label VARCHAR(190) NULL,
            payload_json LONGTEXT NOT NULL,
            diff_json LONGTEXT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_core_entity_snapshots_entity (entity_type, entity_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
}

/**
 * @param array<string,mixed> $before
 * @param array<string,mixed> $after
 * @return array<string,array{before:mixed,after:mixed}>
 */
function entity_snapshots_diff_assoc(array $before, array $after): array
{
    $diff = [];
    $keys = array_values(array_unique(array_merge(array_keys($before), array_keys($after))));
    foreach ($keys as $key) {
        $b = $before[$key] ?? null;
        $a = $after[$key] ?? null;
        if ($b !== $a) {
            $diff[(string) $key] = ['before' => $b, 'after' => $a];
        }
    }
    return $diff;
}

/**
 * @param array<string,mixed> $payload
 * @param array<string,mixed> $diff
 */
function entity_snapshots_save(PDO $pdo, string $entityType, int $entityId, string $operation, array $payload, array $diff = []): void
{
    if ($entityId <= 0 || trim($entityType) === '') {
        return;
    }
    entity_snapshots_ensure_table($pdo);
    $actorUserId = (int) ($_SESSION['user_id'] ?? 0);
    $actorLabel = trim((string) ($_SESSION['user_name'] ?? $_SESSION['user_email'] ?? ''));
    $stmt = $pdo->prepare("
        INSERT INTO core_entity_snapshots (entity_type, entity_id, operation, actor_user_id, actor_label, payload_json, diff_json, created_at)
        VALUES (:entity_type, :entity_id, :operation, :actor_user_id, :actor_label, :payload_json, :diff_json, CURRENT_TIMESTAMP)
    ");
    $stmt->execute([
        ':entity_type' => mb_substr($entityType, 0, 80, 'UTF-8'),
        ':entity_id' => $entityId,
        ':operation' => mb_substr($operation, 0, 40, 'UTF-8'),
        ':actor_user_id' => $actorUserId > 0 ? $actorUserId : null,
        ':actor_label' => $actorLabel !== '' ? mb_substr($actorLabel, 0, 190, 'UTF-8') : null,
        ':payload_json' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ':diff_json' => !empty($diff) ? json_encode($diff, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
    ]);
}

/**
 * @return array<int,array<string,mixed>>
 */
function entity_snapshots_list(PDO $pdo, string $entityType, int $entityId, int $limit = 10): array
{
    if ($entityId <= 0 || trim($entityType) === '') {
        return [];
    }
    entity_snapshots_ensure_table($pdo);
    $limit = max(1, min(50, $limit));
    $stmt = $pdo->prepare("
        SELECT id, operation, actor_user_id, actor_label, payload_json, diff_json, created_at
        FROM core_entity_snapshots
        WHERE entity_type = :entity_type AND entity_id = :entity_id
        ORDER BY id DESC
        LIMIT :lim
    ");
    $stmt->bindValue(':entity_type', $entityType);
    $stmt->bindValue(':entity_id', $entityId, PDO::PARAM_INT);
    $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    foreach ($rows as &$row) {
        $row['payload'] = json_decode((string) ($row['payload_json'] ?? ''), true);
        $row['diff'] = json_decode((string) ($row['diff_json'] ?? ''), true);
        if (!is_array($row['payload'])) $row['payload'] = [];
        if (!is_array($row['diff'])) $row['diff'] = [];
    }
    unset($row);
    return $rows;
}

