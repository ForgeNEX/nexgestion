<?php
declare(strict_types=1);

$path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$correlationId = trim((string) ($_SERVER['HTTP_X_CORRELATION_ID'] ?? 'fixture-correlation'));

if ($path === '/page') {
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><link rel="stylesheet" href="/assets/good.css"><script src="/assets/good.js"></script>';
    exit;
}
if ($path === '/redirect') {
    header('Location: /page', true, 302);
    exit;
}
if ($path === '/broken') {
    header('Location: /missing', true, 302);
    exit;
}
if ($path === '/assets/good.css') {
    header('Content-Type: text/css; charset=utf-8');
    echo 'body{color:#123}';
    exit;
}
if ($path === '/assets/good.js') {
    header('Content-Type: application/javascript; charset=utf-8');
    echo 'window.fixture=true;';
    exit;
}
if ($path === '/api/ping') {
    header('Content-Type: application/json; charset=utf-8');
    header('X-Request-Id: fixture-ping');
    header('X-Correlation-Id: ' . $correlationId);
    echo json_encode(['ok' => true, 'request_id' => 'fixture-ping']);
    exit;
}
if ($path === '/api/unauthorized') {
    http_response_code(401);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Request-Id: fixture-401');
    header('X-Correlation-Id: ' . $correlationId);
    echo json_encode(['ok' => false, 'message' => 'No autorizado', 'request_id' => 'fixture-401']);
    exit;
}
if ($path === '/error') {
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    header('X-Request-Id: fixture-404');
    echo '<!doctype html><p>ID de solicitud: fixture-404</p>';
    exit;
}

http_response_code(404);
header('Content-Type: text/plain; charset=utf-8');
echo 'missing';
