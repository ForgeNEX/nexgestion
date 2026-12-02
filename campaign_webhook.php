<?php
/**
 * Public webhook receiver for campaign delivery providers.
 */

require_once __DIR__ . '/config.php';
if (!CRM_INSTALLED) {
    http_response_code(503);
    echo 'CRM not installed';
    exit;
}
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/src/Mail/brevo_campaign_webhook.php';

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
if (!is_string($payloadRaw) || trim($payloadRaw) === '') {
    $payloadRaw = '{}';
}
$payload = json_decode($payloadRaw, true);
if (!is_array($payload)) {
    http_response_code(400);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'Payload JSON inválido.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$result = ['ok' => false, 'error' => 'Provider no soportado.'];
if ($provider === 'brevo') {
    $isListPayload = array_keys($payload) === range(0, count($payload) - 1);
    $items = $isListPayload ? $payload : [$payload];
    $processed = 0;
    $errors = [];
    foreach ($items as $item) {
        if (!is_array($item)) {
            continue;
        }
        $itemResult = campaign_brevo_webhook_handle($pdo, $item, $headersLower);
        if (($itemResult['ok'] ?? false) === true) {
            $processed++;
            continue;
        }
        $errors[] = (string) ($itemResult['error'] ?? 'Webhook Brevo inválido.');
    }
    $result = $errors === []
        ? ['ok' => true, 'processed' => $processed]
        : ['ok' => false, 'error' => implode(' | ', array_unique($errors)), 'processed' => $processed];
}

$statusCode = ($result['ok'] ?? false) ? 200 : 400;
http_response_code($statusCode);
header('Content-Type: application/json; charset=utf-8');
echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
