<?php
/** @var PDO $pdo */
require_once __DIR__ . '/../../../src/Channels/ChannelMessageService.php';
require_once __DIR__ . '/../../../src/Channels/InboundMessageProcessor.php';

use App\Channels\ChannelMessageService;
use App\Channels\InboundMessageProcessor;

if (!function_exists('wa_json_response')) {
    function wa_json_response(int $status, array $payload): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}

if (!function_exists('wa_get_header')) {
    function wa_get_header(string $name): string
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        return trim((string) ($_SERVER[$key] ?? ''));
    }
}

if (!function_exists('wa_normalize_phone_digits')) {
    function wa_normalize_phone_digits(string $raw): string
    {
        $digits = preg_replace('/\D+/', '', $raw);
        return is_string($digits) ? $digits : '';
    }
}

if (!function_exists('wa_extract_phone_from_chat')) {
    function wa_extract_phone_from_chat(string $chatId): string
    {
        $chat = trim($chatId);
        if ($chat === '') {
            return '';
        }
        $parts = explode('@', $chat, 2);
        return wa_normalize_phone_digits((string) ($parts[0] ?? ''));
    }
}

if (!function_exists('wa_extract_message_id')) {
    function wa_extract_message_id($messageId): string
    {
        if (is_string($messageId) || is_int($messageId) || is_float($messageId)) {
            return trim((string) $messageId);
        }
        if (is_array($messageId)) {
            $candidate = $messageId['id'] ?? $messageId['_serialized'] ?? null;
            if (is_string($candidate) || is_int($candidate) || is_float($candidate)) {
                return trim((string) $candidate);
            }
            return trim(json_encode($messageId, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '');
        }
        return '';
    }
}

$rawBody = file_get_contents('php://input');
if (!is_string($rawBody) || trim($rawBody) === '') {
    wa_json_response(400, ['ok' => false, 'error' => 'payload_empty']);
    return;
}

$signatureSecret = trim((string) app_env('WSERVER_WEBHOOK_HMAC_SECRET', ''));
if ($signatureSecret === '') {
    wa_json_response(503, ['ok' => false, 'error' => 'webhook_secret_not_configured']);
    return;
}
if ($signatureSecret !== '') {
    $incomingSignature = wa_get_header('X-WServer-Signature');
    if ($incomingSignature === '' || !str_starts_with($incomingSignature, 'sha256=')) {
        wa_json_response(401, ['ok' => false, 'error' => 'signature_required']);
        return;
    }
    $expected = 'sha256=' . hash_hmac('sha256', $rawBody, $signatureSecret);
    if (!hash_equals($expected, $incomingSignature)) {
        wa_json_response(401, ['ok' => false, 'error' => 'signature_invalid']);
        return;
    }
}

$decoded = json_decode($rawBody, true);
if (!is_array($decoded)) {
    wa_json_response(400, ['ok' => false, 'error' => 'payload_invalid_json']);
    return;
}

$event = strtolower(trim((string) ($decoded['event'] ?? '')));
if ($event !== 'message.inbound') {
    wa_json_response(200, ['ok' => true, 'ignored' => true, 'reason' => 'event_not_supported']);
    return;
}

$payload = is_array($decoded['payload'] ?? null) ? $decoded['payload'] : [];
$fromRaw = trim((string) ($payload['from'] ?? ''));
$body = trim((string) ($payload['body'] ?? ''));
$isGroup = (bool) ($payload['is_group'] ?? false);
$messageId = wa_extract_message_id($payload['id'] ?? '');
$messageType = trim((string) ($payload['type'] ?? 'chat'));
$emittedAt = trim((string) ($decoded['emitted_at'] ?? ''));
$sourceTimestamp = (string) ($payload['timestamp'] ?? '');

if ($fromRaw === '' || $body === '') {
    wa_json_response(400, ['ok' => false, 'error' => 'from_and_body_required']);
    return;
}

if ($isGroup) {
    wa_json_response(200, ['ok' => true, 'ignored' => true, 'reason' => 'group_message']);
    return;
}

$phoneDigits = wa_extract_phone_from_chat($fromRaw);
if ($phoneDigits === '') {
    wa_json_response(422, ['ok' => false, 'error' => 'phone_not_detected']);
    return;
}

try {
    $result = (new InboundMessageProcessor(new ChannelMessageService($pdo)))->process(
        'whatsapp',
        'message.inbound',
        $messageId,
        $fromRaw,
        $phoneDigits,
        $messageType,
        $body,
        array_merge($decoded, [
            'meta' => [
                'event_emitted_at' => $emittedAt,
                'source_timestamp' => $sourceTimestamp,
            ],
        ])
    );
    wa_json_response(200, $result);
} catch (Throwable $e) {
    error_log('whatsapp inbound error: ' . $e->getMessage());
    wa_json_response(500, ['ok' => false, 'error' => 'internal_error']);
}
