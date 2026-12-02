<?php
/**
 * Supresión global de destinatarios para campañas.
 */

function campaign_suppression_table_exists(PDO $pdo): bool
{
    static $cache = null;
    if (is_bool($cache)) {
        return $cache;
    }
    try {
        $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        if ($driver === 'sqlite') {
            $stmt = $pdo->prepare("SELECT name FROM sqlite_master WHERE type = 'table' AND name = :name LIMIT 1");
            $stmt->execute([':name' => 'email_campaign_suppressions']);
            $cache = trim((string) ($stmt->fetchColumn() ?: '')) === 'email_campaign_suppressions';
            return $cache;
        }
        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM information_schema.tables
            WHERE table_schema = DATABASE()
              AND table_name = 'email_campaign_suppressions'
        ");
        $stmt->execute();
        $cache = ((int) $stmt->fetchColumn()) > 0;
        return $cache;
    } catch (Throwable $e) {
        $cache = false;
        return false;
    }
}

function campaign_suppression_normalize_email(string $email): string
{
    return strtolower(trim($email));
}

function campaign_suppression_upsert(PDO $pdo, string $email, array $data = []): bool
{
    if (!campaign_suppression_table_exists($pdo)) {
        return false;
    }
    $email = campaign_suppression_normalize_email($email);
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    $reasonKey = strtolower(trim((string) ($data['reason_key'] ?? 'manual')));
    if ($reasonKey === '') {
        $reasonKey = 'manual';
    }
    $sourceProvider = trim((string) ($data['source_provider'] ?? ''));
    $sourceEvent = trim((string) ($data['source_event'] ?? ''));
    $sourceCampaignId = (int) ($data['source_campaign_id'] ?? 0);
    $notes = trim((string) ($data['notes'] ?? ''));

    $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    if ($driver === 'sqlite') {
        $sql = "
            INSERT INTO email_campaign_suppressions
                (email, reason_key, source_provider, source_event, source_campaign_id, notes, is_active, created_at, updated_at)
            VALUES
                (:email, :reason_key, :source_provider, :source_event, :source_campaign_id, :notes, 1, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
            ON CONFLICT(email) DO UPDATE SET
                reason_key = excluded.reason_key,
                source_provider = excluded.source_provider,
                source_event = excluded.source_event,
                source_campaign_id = excluded.source_campaign_id,
                notes = excluded.notes,
                is_active = 1,
                updated_at = CURRENT_TIMESTAMP
        ";
    } else {
        $sql = "
            INSERT INTO email_campaign_suppressions
                (email, reason_key, source_provider, source_event, source_campaign_id, notes, is_active, created_at, updated_at)
            VALUES
                (:email, :reason_key, :source_provider, :source_event, :source_campaign_id, :notes, 1, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
            ON DUPLICATE KEY UPDATE
                reason_key = VALUES(reason_key),
                source_provider = VALUES(source_provider),
                source_event = VALUES(source_event),
                source_campaign_id = VALUES(source_campaign_id),
                notes = VALUES(notes),
                is_active = 1,
                updated_at = CURRENT_TIMESTAMP
        ";
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':email' => $email,
        ':reason_key' => $reasonKey,
        ':source_provider' => $sourceProvider !== '' ? $sourceProvider : null,
        ':source_event' => $sourceEvent !== '' ? $sourceEvent : null,
        ':source_campaign_id' => $sourceCampaignId > 0 ? $sourceCampaignId : null,
        ':notes' => $notes !== '' ? $notes : null,
    ]);
    return true;
}

function campaign_suppression_release(PDO $pdo, string $email, array $data = []): bool
{
    if (!campaign_suppression_table_exists($pdo)) {
        return false;
    }
    $email = campaign_suppression_normalize_email($email);
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    $reasonKey = strtolower(trim((string) ($data['reason_key'] ?? 'reactivated')));
    if ($reasonKey === '') {
        $reasonKey = 'reactivated';
    }
    $sourceProvider = trim((string) ($data['source_provider'] ?? ''));
    $sourceEvent = trim((string) ($data['source_event'] ?? ''));
    $sourceCampaignId = (int) ($data['source_campaign_id'] ?? 0);
    $notes = trim((string) ($data['notes'] ?? ''));

    $stmt = $pdo->prepare("
        UPDATE email_campaign_suppressions
        SET reason_key = :reason_key,
            source_provider = :source_provider,
            source_event = :source_event,
            source_campaign_id = :source_campaign_id,
            notes = :notes,
            is_active = 0,
            updated_at = CURRENT_TIMESTAMP
        WHERE LOWER(TRIM(email)) = :email
    ");
    $stmt->execute([
        ':reason_key' => $reasonKey,
        ':source_provider' => $sourceProvider !== '' ? $sourceProvider : null,
        ':source_event' => $sourceEvent !== '' ? $sourceEvent : null,
        ':source_campaign_id' => $sourceCampaignId > 0 ? $sourceCampaignId : null,
        ':notes' => $notes !== '' ? $notes : null,
        ':email' => $email,
    ]);

    return $stmt->rowCount() > 0;
}

function campaign_suppression_find(PDO $pdo, string $email): array
{
    $email = campaign_suppression_normalize_email($email);
    if ($email === '' || !campaign_suppression_table_exists($pdo)) {
        return [];
    }

    $stmt = $pdo->prepare("
        SELECT *
        FROM email_campaign_suppressions
        WHERE LOWER(TRIM(email)) = :email
        LIMIT 1
    ");
    $stmt->execute([':email' => $email]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return is_array($row) ? $row : [];
}

function campaign_suppression_list(PDO $pdo, array $filters = []): array
{
    if (!campaign_suppression_table_exists($pdo)) {
        return [];
    }

    $where = ['1=1'];
    $params = [];

    $email = campaign_suppression_normalize_email((string) ($filters['email'] ?? ''));
    if ($email !== '') {
        $where[] = 'LOWER(TRIM(email)) = :email';
        $params[':email'] = $email;
    }

    if (array_key_exists('is_active', $filters)) {
        $where[] = 'is_active = :is_active';
        $params[':is_active'] = (int) ((bool) $filters['is_active']);
    }

    $reasonKey = strtolower(trim((string) ($filters['reason_key'] ?? '')));
    if ($reasonKey !== '') {
        $where[] = 'LOWER(TRIM(reason_key)) = :reason_key';
        $params[':reason_key'] = $reasonKey;
    }

    $limit = min(250, max(1, (int) ($filters['limit'] ?? 50)));
    $stmt = $pdo->prepare("
        SELECT *
        FROM email_campaign_suppressions
        WHERE " . implode(' AND ', $where) . "
        ORDER BY updated_at DESC, id DESC
        LIMIT :limit
    ");
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value);
    }
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

function campaign_suppression_apply_client_consent(PDO $pdo, string $email, string $source = 'campaign_suppression'): void
{
    $email = campaign_suppression_normalize_email($email);
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return;
    }
    try {
        $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        if ($driver === 'sqlite') {
            $cols = $pdo->query("PRAGMA table_info(clients)")->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $colNames = array_map(static fn(array $row): string => strtolower(trim((string) ($row['name'] ?? ''))), $cols);
            if (!in_array('marketing_consent_status', $colNames, true)) {
                return;
            }
        }
        $stmt = $pdo->prepare("
            UPDATE clients
            SET marketing_consent_status = :status,
                marketing_consent_updated_at = CURRENT_TIMESTAMP,
                marketing_consent_source = :source
            WHERE LOWER(TRIM(COALESCE(email, ''))) = :email
        ");
        $stmt->execute([
            ':status' => 'denied',
            ':source' => $source,
            ':email' => $email,
        ]);
    } catch (Throwable $e) {
    }
}

function campaign_suppression_set_client_consent(PDO $pdo, string $email, string $status, string $source = 'campaign_suppression'): bool
{
    $email = campaign_suppression_normalize_email($email);
    $status = strtolower(trim($status));
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    if (!in_array($status, ['granted', 'denied', 'unknown'], true)) {
        return false;
    }
    try {
        $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        if ($driver === 'sqlite') {
            $cols = $pdo->query("PRAGMA table_info(clients)")->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $colNames = array_map(static fn(array $row): string => strtolower(trim((string) ($row['name'] ?? ''))), $cols);
            if (!in_array('marketing_consent_status', $colNames, true)) {
                return false;
            }
        }
        $stmt = $pdo->prepare("
            UPDATE clients
            SET marketing_consent_status = :status,
                marketing_consent_updated_at = CURRENT_TIMESTAMP,
                marketing_consent_source = :source
            WHERE LOWER(TRIM(COALESCE(email, ''))) = :email
        ");
        $stmt->execute([
            ':status' => $status,
            ':source' => $source,
            ':email' => $email,
        ]);
        return $stmt->rowCount() > 0;
    } catch (Throwable $e) {
        return false;
    }
}

function campaign_suppression_get_preference_snapshot(PDO $pdo, string $email): array
{
    $email = campaign_suppression_normalize_email($email);
    $snapshot = [
        'email' => $email,
        'client_exists' => false,
        'client_id' => null,
        'client_name' => '',
        'marketing_consent_status' => 'unknown',
        'marketing_consent_updated_at' => null,
        'marketing_consent_source' => null,
        'suppressed' => false,
        'suppression' => [],
    ];
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return $snapshot;
    }

    try {
        $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        $hasConsentColumn = true;
        if ($driver === 'sqlite') {
            $cols = $pdo->query("PRAGMA table_info(clients)")->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $colNames = array_map(static fn(array $row): string => strtolower(trim((string) ($row['name'] ?? ''))), $cols);
            $hasConsentColumn = in_array('marketing_consent_status', $colNames, true);
        }
        if ($hasConsentColumn) {
            $stmt = $pdo->prepare("
                SELECT id, name, marketing_consent_status, marketing_consent_updated_at, marketing_consent_source
                FROM clients
                WHERE LOWER(TRIM(COALESCE(email, ''))) = :email
                ORDER BY id DESC
                LIMIT 1
            ");
            $stmt->execute([':email' => $email]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (is_array($row)) {
                $snapshot['client_exists'] = true;
                $snapshot['client_id'] = (int) ($row['id'] ?? 0) ?: null;
                $snapshot['client_name'] = trim((string) ($row['name'] ?? ''));
                $snapshot['marketing_consent_status'] = strtolower(trim((string) ($row['marketing_consent_status'] ?? 'unknown'))) ?: 'unknown';
                $snapshot['marketing_consent_updated_at'] = $row['marketing_consent_updated_at'] ?? null;
                $snapshot['marketing_consent_source'] = $row['marketing_consent_source'] ?? null;
            }
        }
    } catch (Throwable $e) {
    }

    $suppression = campaign_suppression_find($pdo, $email);
    if ($suppression !== []) {
        $snapshot['suppressed'] = ((int) ($suppression['is_active'] ?? 0)) === 1;
        $snapshot['suppression'] = $suppression;
    }

    return $snapshot;
}
