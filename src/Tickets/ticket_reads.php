<?php
declare(strict_types=1);

function tickets_reads_table_exists(PDO $pdo): bool
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    try {
        if (function_exists('table_exists') && defined('DB_DRIVER')) {
            $cache = table_exists($pdo, (string) DB_DRIVER, 'ticket_staff_reads');
            return $cache;
        }
        $pdo->query('SELECT 1 FROM ticket_staff_reads LIMIT 1');
        $cache = true;
        return true;
    } catch (Throwable) {
        $cache = false;
        return false;
    }
}

function tickets_unread_count_for_user(PDO $pdo, int $userId): int
{
    if ($userId <= 0 || !tickets_reads_table_exists($pdo)) {
        return 0;
    }
    try {
        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM mod_tickets t
            LEFT JOIN ticket_staff_reads r
              ON r.ticket_id = t.id
             AND r.user_id = :user_id
            WHERE r.read_at IS NULL
               OR t.updated_at > r.read_at
        ");
        $stmt->execute([':user_id' => $userId]);
        return (int) $stmt->fetchColumn();
    } catch (Throwable) {
        return 0;
    }
}

function tickets_unread_count_for_user_cached(PDO $pdo, int $userId, int $ttl = 15): int
{
    if ($userId <= 0) {
        return 0;
    }

    $cacheKey = 'tickets:unread:user:' . $userId;
    try {
        if (function_exists('app_cache')) {
            $cached = app_cache()->get($cacheKey);
            if (is_int($cached) || (is_string($cached) && ctype_digit($cached))) {
                return max(0, (int) $cached);
            }
        }
    } catch (Throwable) {
        // La lectura del badge no debe depender de la cache.
    }

    $count = tickets_unread_count_for_user($pdo, $userId);
    try {
        if (function_exists('app_cache')) {
            app_cache()->set($cacheKey, $count, max(1, $ttl));
        }
    } catch (Throwable) {
        // El resultado de esta petición sigue siendo válido aunque no se cachee.
    }

    return $count;
}

/**
 * Read model compacto para superficies operativas que ya autorizaron Tickets.
 * No aplica permisos: la superficie llamadora debe comprobar `tickets.ver`
 * antes de invocarlo, igual que ocurre con el listado de Tickets.
 *
 * @return list<array{id:int,title:string,status:string,priority:string,updated_at:string}>
 */
function tickets_recent_for_staff(PDO $pdo, int $limit = 6): array
{
    $limit = max(1, min(12, $limit));

    try {
        $driver = strtolower((string) (defined('DB_DRIVER') ? DB_DRIVER : $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)));
        $fallbackTitle = $driver === 'sqlite' ? "('#' || id)" : "CONCAT('#', id)";
        $stmt = $pdo->query("
            SELECT
                id,
                COALESCE(NULLIF(TRIM(subject), ''), NULLIF(TRIM(guest_name), ''), NULLIF(TRIM(guest_email), ''), {$fallbackTitle}) AS title,
                COALESCE(NULLIF(TRIM(status), ''), 'open') AS status,
                COALESCE(NULLIF(TRIM(priority), ''), 'normal') AS priority,
                updated_at
            FROM mod_tickets
            ORDER BY updated_at DESC, id DESC
            LIMIT {$limit}
        ");
        $rows = $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    } catch (Throwable) {
        return [];
    }

    return array_map(static function (array $row): array {
        $updatedRaw = trim((string) ($row['updated_at'] ?? ''));
        $updatedTs = $updatedRaw !== '' ? strtotime($updatedRaw) : false;

        return [
            'id' => (int) ($row['id'] ?? 0),
            'title' => (string) ($row['title'] ?? 'Ticket'),
            'status' => (string) ($row['status'] ?? 'open'),
            'priority' => (string) ($row['priority'] ?? 'normal'),
            'updated_at' => $updatedTs !== false ? date('d/m/Y H:i', $updatedTs) : 'Sin fecha',
        ];
    }, $rows);
}

function tickets_mark_read(PDO $pdo, int $ticketId, int $userId): void
{
    if ($ticketId <= 0 || $userId <= 0 || !tickets_reads_table_exists($pdo)) {
        return;
    }
    try {
        $driver = strtolower((string) (defined('DB_DRIVER') ? DB_DRIVER : $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)));
        if ($driver === 'sqlite') {
            $stmt = $pdo->prepare("
                INSERT INTO ticket_staff_reads (ticket_id, user_id, read_at)
                VALUES (:ticket_id, :user_id, CURRENT_TIMESTAMP)
                ON CONFLICT(ticket_id, user_id) DO UPDATE SET read_at = CURRENT_TIMESTAMP
            ");
        } else {
            $stmt = $pdo->prepare("
                INSERT INTO ticket_staff_reads (ticket_id, user_id, read_at)
                VALUES (:ticket_id, :user_id, CURRENT_TIMESTAMP)
                ON DUPLICATE KEY UPDATE read_at = CURRENT_TIMESTAMP
            ");
        }
        $stmt->execute([
            ':ticket_id' => $ticketId,
            ':user_id' => $userId,
        ]);
    } catch (Throwable) {
    }
}

function tickets_mark_unread(PDO $pdo, int $ticketId, int $userId): void
{
    if ($ticketId <= 0 || $userId <= 0 || !tickets_reads_table_exists($pdo)) {
        return;
    }
    try {
        $stmt = $pdo->prepare('DELETE FROM ticket_staff_reads WHERE ticket_id = :ticket_id AND user_id = :user_id');
        $stmt->execute([
            ':ticket_id' => $ticketId,
            ':user_id' => $userId,
        ]);
    } catch (Throwable) {
    }
}
