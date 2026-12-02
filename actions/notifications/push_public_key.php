<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 2) . '/config.php';

header('Content-Type: application/json; charset=UTF-8');

$user = auth_get_current_user($pdo);
if (!$user) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Sesión no válida.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$publicKey = trim((string) app_env('WEBPUSH_VAPID_PUBLIC_KEY', ''));
if ($publicKey === '') {
    echo json_encode(['ok' => false, 'error' => 'Push no configurado.'], JSON_UNESCAPED_UNICODE);
    exit;
}

echo json_encode(['ok' => true, 'public_key' => $publicKey], JSON_UNESCAPED_UNICODE);

