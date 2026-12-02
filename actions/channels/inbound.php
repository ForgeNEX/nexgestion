<?php
/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../helpers.php';
require_once __DIR__ . '/../../src/Channels/ChannelMessageService.php';
require_once __DIR__ . '/../../src/Channels/InboundMessageProcessor.php';

use App\Channels\ChannelMessageService;
use App\Channels\InboundMessageProcessor;

header('Content-Type: application/json; charset=utf-8');

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($method !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'method_not_allowed'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$rawBody = file_get_contents('php://input');
if (!is_string($rawBody) || trim($rawBody) === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'payload_empty'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$decoded = json_decode($rawBody, true);
if (!is_array($decoded)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'payload_invalid_json'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$provider = strtolower(trim((string) ($decoded['provider'] ?? '')));
$event = strtolower(trim((string) ($decoded['event'] ?? '')));
$externalEventId = trim((string) ($decoded['external_event_id'] ?? ''));
$remoteChatId = trim((string) ($decoded['remote_chat_id'] ?? ''));
$contactRef = trim((string) ($decoded['contact_ref'] ?? ''));
$messageType = trim((string) ($decoded['message_type'] ?? 'text'));
$messageBody = trim((string) ($decoded['body'] ?? ''));
$eventPayload = is_array($decoded['payload'] ?? null) ? $decoded['payload'] : $decoded;

$providerKey = strtoupper((string) preg_replace('/[^A-Z0-9]+/', '_', $provider));
$sharedSecret = trim((string) app_env($providerKey !== '' ? 'CHANNELS_INBOUND_SECRET_' . $providerKey : '', ''));
if ($sharedSecret === '') {
    $sharedSecret = trim((string) app_env('CHANNELS_INBOUND_SECRET', ''));
}
if ($sharedSecret === '') {
    error_log('channels inbound rejected: missing shared secret for provider=' . ($provider !== '' ? $provider : 'unknown'));
    http_response_code(503);
    echo json_encode(['ok' => false, 'error' => 'inbound_not_configured'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$signature = trim((string) ($_SERVER['HTTP_X_CHANNEL_SIGNATURE'] ?? $_SERVER['HTTP_X_CRM_SIGNATURE'] ?? $_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? ''));
if ($signature === '') {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'signature_missing'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$normalizedSignature = strtolower($signature);
if (str_starts_with($normalizedSignature, 'sha256=')) {
    $normalizedSignature = substr($normalizedSignature, 7);
}
$expectedSignature = strtolower(hash_hmac('sha256', $rawBody, $sharedSecret));
if ($normalizedSignature === '' || !hash_equals($expectedSignature, $normalizedSignature)) {
    error_log('channels inbound rejected: invalid signature for provider=' . ($provider !== '' ? $provider : 'unknown'));
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'signature_invalid'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

try {
    $processor = new InboundMessageProcessor(new ChannelMessageService($pdo));
    $result = $processor->process(
        $provider,
        $event,
        $externalEventId,
        $remoteChatId,
        $contactRef,
        $messageType,
        $messageBody,
        $eventPayload
    );
    http_response_code(($result['ok'] ?? false) === true ? 200 : 400);
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
} catch (Throwable $e) {
    error_log('channels inbound error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'internal_error'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
