<?php
declare(strict_types=1);

/**
 * Devuelve el punto de partida de una conexión en tiempo real sin reproducir
 * como eventos nuevos todo el histórico pendiente del usuario.
 *
 * @return array{latest_id:int,unread:int}
 */
function core_notif_realtime_snapshot(PDO $pdo, int $userId): array
{
    if ($userId <= 0) {
        return ['latest_id' => 0, 'unread' => 0];
    }
    try {
        $stmt = $pdo->prepare("SELECT
                COALESCE(MAX(id), 0) AS latest_id,
                COALESCE(SUM(CASE WHEN is_read = 0 THEN 1 ELSE 0 END), 0) AS unread
            FROM notifications
            WHERE user_id = :user_id OR user_id IS NULL");
        $stmt->execute([':user_id' => $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        return [
            'latest_id' => max(0, (int) ($row['latest_id'] ?? 0)),
            'unread' => max(0, (int) ($row['unread'] ?? 0)),
        ];
    } catch (Throwable) {
        return ['latest_id' => 0, 'unread' => 0];
    }
}

function core_notif_admin_user_ids(PDO $pdo): array
{
    try {
        $stmt = $pdo->query("
            SELECT u.id, COALESCE(g.name, '') AS group_name
            FROM users u
            LEFT JOIN groups g ON g.id = u.group_id
            WHERE (u.status IS NULL OR LOWER(TRIM(u.status)) <> 'inactivo')
        ");
        $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    } catch (Throwable $e) {
        return [];
    }
    $ids = [];
    foreach ($rows as $row) {
        $groupName = strtolower(trim((string) ($row['group_name'] ?? '')));
        if (!in_array($groupName, ['administrador', 'admin', 'administrator'], true)) {
            continue;
        }
        $uid = (int) ($row['id'] ?? 0);
        if ($uid > 0) {
            $ids[$uid] = $uid;
        }
    }
    return array_values($ids);
}

function core_notif_client_staff_user_ids(PDO $pdo, int $clientId): array
{
    if ($clientId <= 0) {
        return [];
    }
    try {
        $stmt = $pdo->prepare('SELECT user_id FROM client_staff_assignments WHERE client_id = :client_id');
        $stmt->execute([':client_id' => $clientId]);
        $rows = $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
    } catch (Throwable $e) {
        return [];
    }
    $ids = [];
    foreach ($rows as $raw) {
        $uid = (int) $raw;
        if ($uid > 0) {
            $ids[$uid] = $uid;
        }
    }
    return array_values($ids);
}

function core_notif_push_users(
    PDO $pdo,
    array $userIds,
    string $title,
    string $detail,
    string $href,
    string $source,
    int $actorUserId = 0,
    array $entityRefs = [],
    string $delivery = 'urgent'
): void {
    if (!function_exists('core_notify')) {
        return;
    }
    $title = trim($title) !== '' ? trim($title) : 'Actualización CRM';
    $detail = trim($detail) !== '' ? trim($detail) : 'Se registró un cambio.';
    $href = trim($href) !== '' ? trim($href) : 'router.php?view=dashboard';
    $clean = [];
    foreach ($userIds as $candidate) {
        $uid = (int) $candidate;
        if ($uid <= 0) {
            continue;
        }
        if ($actorUserId > 0 && $uid === $actorUserId) {
            continue;
        }
        $clean[$uid] = $uid;
    }
    foreach ($clean as $uid) {
        core_notify($uid, mb_substr($title . ': ' . $detail, 0, 255, 'UTF-8'), 'info', mb_substr($href, 0, 255, 'UTF-8'), [
            'source' => $source,
            'entities' => $entityRefs,
            'delivery' => $delivery,
        ]);
    }
}

function core_notif_table_exists(PDO $pdo, string $tableName): bool
{
    static $cache = [];
    $key = strtolower(trim($tableName));
    if ($key === '') {
        return false;
    }
    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }
    $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    if ($driver === 'sqlite') {
        $stmt = $pdo->prepare("SELECT name FROM sqlite_master WHERE type = 'table' AND name = :name LIMIT 1");
        $stmt->execute([':name' => $tableName]);
        return $cache[$key] = (bool) $stmt->fetchColumn();
    }
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :name");
    $stmt->execute([':name' => $tableName]);
    return $cache[$key] = ((int) $stmt->fetchColumn()) > 0;
}

function core_notif_entity_exists(PDO $pdo, string $entityType, int $entityId): bool
{
    if ($entityId <= 0) {
        return false;
    }
    $entityType = function_exists('app_notification_normalize_entity_type')
        ? app_notification_normalize_entity_type($entityType)
        : strtolower(trim($entityType));
    if ($entityType === 'client') {
        if (!core_notif_table_exists($pdo, 'clients')) {
            return false;
        }
        $stmt = $pdo->prepare('SELECT 1 FROM clients WHERE id = :id LIMIT 1');
    } elseif ($entityType === 'budget') {
        if (!core_notif_table_exists($pdo, 'core_budgets')) {
            return false;
        }
        $stmt = $pdo->prepare('SELECT 1 FROM core_budgets WHERE id = :id LIMIT 1');
    } elseif ($entityType === 'proposal') {
        if (!core_notif_table_exists($pdo, 'core_proposals')) {
            return false;
        }
        $stmt = $pdo->prepare('SELECT 1 FROM core_proposals WHERE id = :id LIMIT 1');
    } elseif ($entityType === 'invoice') {
        if (!core_notif_table_exists($pdo, 'billing_invoices')) {
            return false;
        }
        $stmt = $pdo->prepare('SELECT 1 FROM billing_invoices WHERE id = :id LIMIT 1');
    } elseif ($entityType === 'prospect') {
        if (!core_notif_table_exists($pdo, 'prospects')) {
            return false;
        }
        $stmt = $pdo->prepare('SELECT 1 FROM prospects WHERE id = :id LIMIT 1');
    } elseif ($entityType === 'task') {
        if (!core_notif_table_exists($pdo, 'tasks')) {
            return false;
        }
        $stmt = $pdo->prepare('SELECT 1 FROM tasks WHERE id = :id LIMIT 1');
    } elseif ($entityType === 'note') {
        if (!core_notif_table_exists($pdo, 'core_notes')) {
            return false;
        }
        $stmt = $pdo->prepare('SELECT 1 FROM core_notes WHERE id = :id LIMIT 1');
    } elseif ($entityType === 'ticket') {
        if (!core_notif_table_exists($pdo, 'mod_tickets')) {
            return false;
        }
        $stmt = $pdo->prepare('SELECT 1 FROM mod_tickets WHERE id = :id LIMIT 1');
    } elseif ($entityType === 'calendar_event') {
        if (!core_notif_table_exists($pdo, 'core_calendar_events')) {
            return false;
        }
        $stmt = $pdo->prepare('SELECT 1 FROM core_calendar_events WHERE id = :id LIMIT 1');
    } else {
        return true;
    }
    $stmt->execute([':id' => $entityId]);
    return (bool) $stmt->fetchColumn();
}

function core_notif_delete_entity_notifications(PDO $pdo, string $entityType, int $entityId): void
{
    $entityType = function_exists('app_notification_normalize_entity_type')
        ? app_notification_normalize_entity_type($entityType)
        : strtolower(trim($entityType));
    if ($entityType === '' || $entityId <= 0) {
        return;
    }
    $notificationIds = [];
    if (core_notif_table_exists($pdo, 'notification_entities')) {
        $stmt = $pdo->prepare("
            SELECT notification_id
            FROM notification_entities
            WHERE entity_type = :entity_type
              AND entity_id = :entity_id
        ");
        $stmt->execute([
            ':entity_type' => $entityType,
            ':entity_id' => $entityId,
        ]);
        $notificationIds = array_values(array_unique(array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [])));
    }
    if (empty($notificationIds)) {
        return;
    }
    $placeholders = implode(',', array_fill(0, count($notificationIds), '?'));
    $deleteStmt = $pdo->prepare("DELETE FROM notifications WHERE id IN ($placeholders)");
    $deleteStmt->execute($notificationIds);
}

function core_notif_purge_orphans(PDO $pdo, int $userId, string $visibleSince): void
{
    if ($userId <= 0 || !core_notif_table_exists($pdo, 'notifications')) {
        return;
    }
    $stmt = $pdo->prepare("
        SELECT n.id, n.href
        FROM notifications n
        WHERE (n.user_id = :uid OR n.user_id IS NULL)
          AND (
                n.is_read = 0
                OR n.created_at >= :visible_since
              )
    ");
    $stmt->execute([
        ':uid' => $userId,
        ':visible_since' => $visibleSince,
    ]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $storedByNotification = [];
    if (core_notif_table_exists($pdo, 'notification_entities')) {
        $ids = array_values(array_filter(array_map(static fn (array $row): int => (int) ($row['id'] ?? 0), $rows)));
        if ($ids !== []) {
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $storedStmt = $pdo->prepare("SELECT notification_id, entity_type, entity_id FROM notification_entities WHERE notification_id IN ($placeholders)");
            $storedStmt->execute($ids);
            foreach ($storedStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $storedRow) {
                $nid = (int) ($storedRow['notification_id'] ?? 0);
                if ($nid <= 0) {
                    continue;
                }
                $storedByNotification[$nid][] = [
                    'entity_type' => (string) ($storedRow['entity_type'] ?? ''),
                    'entity_id' => (int) ($storedRow['entity_id'] ?? 0),
                ];
            }
        }
    }
    $staleIds = [];
    foreach ($rows as $row) {
        $notificationId = (int) ($row['id'] ?? 0);
        if ($notificationId <= 0) {
            continue;
        }
        $href = trim((string) ($row['href'] ?? ''));
        $refs = $storedByNotification[$notificationId] ?? [];
        if ($refs === [] && function_exists('app_notification_infer_entity_refs')) {
            $refs = app_notification_infer_entity_refs($href, []);
        }
        if ($href === '' && $refs === []) {
            $staleIds[$notificationId] = $notificationId;
            continue;
        }
        if ($refs === []) {
            continue;
        }
        foreach ($refs as $entityRef) {
            $entityType = (string) ($entityRef['entity_type'] ?? '');
            $entityId = (int) ($entityRef['entity_id'] ?? 0);
            if (!core_notif_entity_exists($pdo, $entityType, $entityId)) {
                $staleIds[$notificationId] = $notificationId;
                break;
            }
        }
    }
    if (empty($staleIds)) {
        return;
    }
    $placeholders = implode(',', array_fill(0, count($staleIds), '?'));
    $deleteStmt = $pdo->prepare("DELETE FROM notifications WHERE id IN ($placeholders)");
    $deleteStmt->execute(array_values($staleIds));
}

function core_notif_purge_orphans_for_active_users(PDO $pdo, string $visibleSince): int
{
    try {
        $stmt = $pdo->query("\n            SELECT id\n            FROM users\n            WHERE status IS NULL OR LOWER(TRIM(status)) <> 'inactivo'\n        ");
        $userIds = array_values(array_filter(array_map('intval', $stmt ? ($stmt->fetchAll(PDO::FETCH_COLUMN) ?: []) : [])));
    } catch (Throwable) {
        return 0;
    }

    $processed = 0;
    foreach ($userIds as $userId) {
        try {
            core_notif_purge_orphans($pdo, $userId, $visibleSince);
            $processed++;
        } catch (Throwable) {
            // Una cuenta o entidad inconsistente no debe detener el mantenimiento.
        }
    }

    return $processed;
}

function core_notif_notification_is_valid(PDO $pdo, int $notificationId): bool
{
    if ($notificationId <= 0 || !core_notif_table_exists($pdo, 'notifications')) {
        return false;
    }
    $stmt = $pdo->prepare('SELECT id, href FROM notifications WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $notificationId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$row) {
        return false;
    }

    $href = trim((string) ($row['href'] ?? ''));
    $refs = [];
    if (core_notif_table_exists($pdo, 'notification_entities')) {
        $refsStmt = $pdo->prepare('SELECT entity_type, entity_id FROM notification_entities WHERE notification_id = :id');
        $refsStmt->execute([':id' => $notificationId]);
        $refs = $refsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
    if ($refs === [] && function_exists('app_notification_infer_entity_refs')) {
        $refs = app_notification_infer_entity_refs($href, []);
    }
    if ($href === '' && $refs === []) {
        return false;
    }
    if ($refs === []) {
        return true;
    }

    foreach ($refs as $entityRef) {
        $entityType = (string) ($entityRef['entity_type'] ?? '');
        $entityId = (int) ($entityRef['entity_id'] ?? 0);
        if (!core_notif_entity_exists($pdo, $entityType, $entityId)) {
            return false;
        }
    }
    return true;
}
