<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 2) . '/helpers.php';
require_once __DIR__ . '/_guard.php';

header('Content-Type: application/json; charset=UTF-8');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Método no permitido.'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!notification_require_csrf_request()) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Token de seguridad no válido.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$user = auth_get_current_user($pdo);
if (!$user) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Sesión no válida.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$payload = json_decode((string) file_get_contents('php://input'), true);
$payload = is_array($payload) ? $payload : [];
$notificationId = (int) ($payload['id'] ?? ($_POST['id'] ?? 0));
$requestedMinutes = (int) ($payload['minutes'] ?? ($_POST['minutes'] ?? 1440));
$allowedMinutes = [60, 1440, 10080];
$minutes = in_array($requestedMinutes, $allowedMinutes, true) ? $requestedMinutes : 1440;
$userId = (int) ($user['id'] ?? 0);

if ($notificationId <= 0) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'ID de notificación no válido.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$until = date('Y-m-d H:i:s', time() + ($minutes * 60));
$snoozed = function_exists('app_notification_attention_snooze')
    && app_notification_attention_snooze($pdo, $userId, $notificationId, $until);

if (!$snoozed) {
    http_response_code(409);
    echo json_encode(['ok' => false, 'error' => 'Este aviso ya no admite aplazamiento.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE (user_id = :uid OR user_id IS NULL) AND is_read = 0");
$countStmt->execute([':uid' => $userId]);
echo json_encode([
    'ok' => true,
    'id' => $notificationId,
    'minutes' => $minutes,
    'snoozed_until' => $until,
    'unread' => (int) $countStmt->fetchColumn(),
], JSON_UNESCAPED_UNICODE);
