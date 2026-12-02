<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 2) . '/src/Tickets/ticket_reads.php';

header('Content-Type: application/json; charset=UTF-8');

$user = auth_get_current_user($pdo);
if (!$user) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Sesion no valida.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$userId = (int) ($user['id'] ?? 0);

try {
    echo json_encode([
        'ok' => true,
        'unread' => tickets_unread_count_for_user($pdo, $userId),
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'No se pudo calcular el contador.'], JSON_UNESCAPED_UNICODE);
}
