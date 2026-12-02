<?php
/**
 * Marca todas las notificaciones del usuario como leídas.
 */
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 2) . '/helpers.php';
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

try {
    if (notification_table_exists($pdo, 'notifications')) {
        $stmt = $pdo->prepare("\n            UPDATE notifications\n            SET is_read = 1\n            WHERE is_read = 0\n              AND (user_id = :uid OR user_id IS NULL)\n        ");
        $stmt->execute([':uid' => $userId]);
        if (function_exists('app_notification_attention_mark_all_read')) {
            app_notification_attention_mark_all_read($pdo, $userId);
        }
    }
    if (notification_table_exists($pdo, 'chat_notifications')) {
        $chatStmt = $pdo->prepare("\n            UPDATE chat_notifications\n            SET is_read = 1,\n                read_at = CURRENT_TIMESTAMP\n            WHERE is_read = 0\n              AND user_id = :uid\n        ");
        $chatStmt->execute([':uid' => $userId]);
    }

    echo json_encode([
        'ok' => true,
        'unread' => 0,
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'No se pudieron marcar las notificaciones.'], JSON_UNESCAPED_UNICODE);
}
