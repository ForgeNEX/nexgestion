<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 2) . '/helpers.php';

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

$uid = (int) ($user['id'] ?? 0);
if ($uid <= 0) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Usuario inválido.'], JSON_UNESCAPED_UNICODE);
    exit;
}

core_notify($uid, 'Prueba push: sincronización campana + escritorio operativa.', 'info', 'router.php?view=dashboard', [
    'source' => 'push_test',
]);

echo json_encode(['ok' => true, 'message' => 'Notificación de prueba encolada.'], JSON_UNESCAPED_UNICODE);

