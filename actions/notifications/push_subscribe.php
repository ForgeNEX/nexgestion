<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';

header('Content-Type: application/json; charset=UTF-8');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Método no permitido.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$user = auth_get_current_user($pdo);
if (!$user) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Sesión no válida.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$payload = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($payload)) {
    $payload = [];
}

$endpoint = trim((string) ($payload['endpoint'] ?? ''));
$keys = isset($payload['keys']) && is_array($payload['keys']) ? $payload['keys'] : [];
$p256dh = trim((string) ($keys['p256dh'] ?? ''));
$authSecret = trim((string) ($keys['auth'] ?? ''));

if ($endpoint === '' || $p256dh === '' || $authSecret === '') {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Suscripción inválida.'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    if ($driver === 'sqlite') {
        $stmt = $pdo->prepare("
            INSERT INTO push_subscriptions (user_id, endpoint, p256dh, auth_secret, user_agent, is_active, updated_at)
            VALUES (:user_id, :endpoint, :p256dh, :auth_secret, :user_agent, 1, CURRENT_TIMESTAMP)
            ON CONFLICT(user_id, endpoint) DO UPDATE SET
                p256dh = excluded.p256dh,
                auth_secret = excluded.auth_secret,
                user_agent = excluded.user_agent,
                is_active = 1,
                updated_at = CURRENT_TIMESTAMP
        ");
    } else {
        $stmt = $pdo->prepare("
            INSERT INTO push_subscriptions (user_id, endpoint, p256dh, auth_secret, user_agent, is_active, updated_at)
            VALUES (:user_id, :endpoint, :p256dh, :auth_secret, :user_agent, 1, NOW())
            ON DUPLICATE KEY UPDATE
                p256dh = VALUES(p256dh),
                auth_secret = VALUES(auth_secret),
                user_agent = VALUES(user_agent),
                is_active = 1,
                updated_at = NOW()
        ");
    }
    $stmt->execute([
        ':user_id' => (int) ($user['id'] ?? 0),
        ':endpoint' => $endpoint,
        ':p256dh' => $p256dh,
        ':auth_secret' => $authSecret,
        ':user_agent' => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
    ]);
    echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'No se pudo guardar la suscripción push.'], JSON_UNESCAPED_UNICODE);
}

