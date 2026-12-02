<?php
/**
 * Marca una notificación individual como leída.
 */
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 2) . '/helpers.php';
require_once dirname(__DIR__, 2) . '/src/Notifications/core_activity_notifications.php';
require_once __DIR__ . '/_guard.php';

function notification_table_exists(PDO $pdo, string $tableName): bool
{
    static $cache = [];
    $key = strtolower($tableName);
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

header('Content-Type: application/json; charset=UTF-8');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Método no permitido.'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!notification_require_csrf_request()) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Token de seguridad no válido. Recarga la página e inténtalo de nuevo.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$user = auth_get_current_user($pdo);
if (!$user) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Sesión no válida.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$userId = (int) ($user['id'] ?? 0);
$payload = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($payload)) {
    $payload = [];
}

$notificationId = (int) ($payload['id'] ?? ($_POST['id'] ?? 0));
$source = strtolower(trim((string) ($payload['source'] ?? ($_POST['source'] ?? 'notifications'))));
if ($notificationId <= 0) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'ID de notificación no válido.'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $notificationHref = '';
    if ($source !== 'corechat') {
        $hrefStmt = $pdo->prepare('SELECT href FROM notifications WHERE id = :id AND (user_id = :uid OR user_id IS NULL) LIMIT 1');
        $hrefStmt->execute([
            ':id' => $notificationId,
            ':uid' => $userId,
        ]);
        $notificationHref = trim((string) ($hrefStmt->fetchColumn() ?: ''));
    }

    if ($source !== 'corechat' && !core_notif_notification_is_valid($pdo, $notificationId)) {
        $pdo->prepare('DELETE FROM notifications WHERE id = :id AND (user_id = :uid OR user_id IS NULL)')->execute([
            ':id' => $notificationId,
            ':uid' => $userId,
        ]);
        $countStmt = $pdo->prepare("\n            SELECT COUNT(*)\n            FROM notifications\n            WHERE (user_id = :uid OR user_id IS NULL)\n              AND is_read = 0\n        ");
        $countStmt->execute([':uid' => $userId]);
        $unread = (int) $countStmt->fetchColumn();
        if (notification_table_exists($pdo, 'chat_notifications')) {
            $chatCountStmt = $pdo->prepare("\n                SELECT COUNT(*)\n                FROM chat_notifications\n                WHERE user_id = :uid\n                  AND is_read = 0\n            ");
            $chatCountStmt->execute([':uid' => $userId]);
            $unread += (int) $chatCountStmt->fetchColumn();
        }
        echo json_encode([
            'ok' => true,
            'id' => $notificationId,
            'source' => $source,
            'unread' => $unread,
            'purged' => true,
            'href' => $notificationHref,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($source === 'corechat' && notification_table_exists($pdo, 'chat_notifications')) {
        $stmt = $pdo->prepare("\n            UPDATE chat_notifications\n            SET is_read = 1,\n                read_at = CURRENT_TIMESTAMP\n            WHERE id = :id\n              AND user_id = :uid\n              AND is_read = 0\n        ");
        $stmt->execute([':id' => $notificationId, ':uid' => $userId]);
    } else {
        $stmt = $pdo->prepare("\n            UPDATE notifications\n            SET is_read = 1\n            WHERE id = :id\n              AND is_read = 0\n              AND (user_id = :uid OR user_id IS NULL)\n        ");
        $stmt->execute([':id' => $notificationId, ':uid' => $userId]);
        if (function_exists('app_notification_attention_mark_read')) {
            app_notification_attention_mark_read($pdo, $userId, $notificationId);
        }
    }

    $unread = 0;

    $countStmt = $pdo->prepare("\n        SELECT COUNT(*)\n        FROM notifications\n        WHERE (user_id = :uid OR user_id IS NULL)\n          AND is_read = 0\n    ");
    $countStmt->execute([':uid' => $userId]);
    $unread += (int) $countStmt->fetchColumn();

    if (notification_table_exists($pdo, 'chat_notifications')) {
        $chatCountStmt = $pdo->prepare("\n            SELECT COUNT(*)\n            FROM chat_notifications\n            WHERE user_id = :uid\n              AND is_read = 0\n        ");
        $chatCountStmt->execute([':uid' => $userId]);
        $unread += (int) $chatCountStmt->fetchColumn();
    }

    echo json_encode([
        'ok' => true,
        'id' => $notificationId,
        'source' => $source,
        'unread' => $unread,
        'purged' => false,
        'href' => $notificationHref,
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'No se pudo marcar la notificación.'], JSON_UNESCAPED_UNICODE);
}
