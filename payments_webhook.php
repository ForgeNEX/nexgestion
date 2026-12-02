<?php
/**
 * Public webhook receiver for payment providers.
 */

require_once __DIR__ . '/config.php';
if (!CRM_INSTALLED) {
    http_response_code(503);
    echo 'CRM not installed';
    exit;
}
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($method !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'Metodo HTTP no permitido.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$provider = strtolower(trim((string) ($_GET['provider'] ?? $_POST['provider'] ?? '')));
if ($provider === '') {
    http_response_code(400);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'Provider requerido.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$headersLower = [];
foreach ($_SERVER as $k => $v) {
    if (!is_string($k) || !str_starts_with($k, 'HTTP_')) {
        continue;
    }
    $name = strtolower(str_replace('_', '-', substr($k, 5)));
    $headersLower[$name] = (string) $v;
}

$payloadRaw = file_get_contents('php://input');
if (!is_string($payloadRaw)) {
    $payloadRaw = '';
}

$result = app_payments()->handleWebhook($provider, $payloadRaw, $headersLower);
$statusCode = ($result['ok'] ?? false) ? 200 : 400;

http_response_code($statusCode);
header('Content-Type: application/json; charset=utf-8');
echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
