<?php
declare(strict_types=1);

$basePath = realpath(__DIR__ . '/../../../');
if (!$basePath) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'Path_Resolution_Error']);
    exit;
}

require_once $basePath . '/db.php';
require_once $basePath . '/helpers.php';
require_once __DIR__ . '/../lib.php';

header('Content-Type: application/json; charset=utf-8');
$respond = static function (int $status, array $payload): never {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
};

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
    $respond(405, ['ok' => false, 'error' => 'Método no permitido.']);
}
if (!isset($pdo) || !$pdo instanceof PDO) {
    $respond(500, ['ok' => false, 'error' => 'Conexión de base de datos no disponible.']);
}

$rawBody = file_get_contents('php://input');
$rawBody = is_string($rawBody) ? $rawBody : '';
if ($rawBody === '' || strlen($rawBody) > 524288) {
    $respond(400, ['ok' => false, 'error' => 'Payload inválido.']);
}
$payload = json_decode($rawBody, true);
if (!is_array($payload)) {
    $respond(400, ['ok' => false, 'error' => 'JSON inválido.']);
}

$settings = zulip_get_settings($pdo);
$endpointId = max(0, (int) ($settings['webhook_endpoint_id'] ?? 0));
if ($endpointId <= 0) {
    $respond(503, ['ok' => false, 'error' => 'Endpoint de Zulip no configurado.']);
}
$stmt = $pdo->prepare('SELECT secret FROM webhook_endpoints WHERE id = :id AND name = :name LIMIT 1');
$stmt->execute([':id' => $endpointId, ':name' => ZULIP_ENDPOINT_NAME]);
$secret = trim((string) ($stmt->fetchColumn() ?: ''));
if ($secret === '') {
    $respond(503, ['ok' => false, 'error' => 'Firma del endpoint de Zulip no configurada.']);
}

$signature = trim((string) ($_SERVER['HTTP_X_CRM_SIGNATURE'] ?? ''));
$expectedSignature = 'sha256=' . hash_hmac('sha256', $rawBody, $secret);
if ($signature === '' || !hash_equals($expectedSignature, $signature)) {
    $respond(401, ['ok' => false, 'error' => 'Firma inválida.']);
}

$headerEvent = strtolower(trim((string) ($_SERVER['HTTP_X_CRM_EVENT'] ?? '')));
$payloadEvent = strtolower(trim((string) ($payload['event'] ?? '')));
if ($headerEvent === '' || $headerEvent !== $payloadEvent || !in_array($payloadEvent, ['ticket.created', ZULIP_TRIGGER_EVENT], true)) {
    $respond(400, ['ok' => false, 'error' => 'Evento no soportado.']);
}
if ((int) ($settings['enabled'] ?? 0) !== 1) {
    $respond(204, ['ok' => true, 'ignored' => true]);
}

try {
    $context = zulip_context_from_webhook($payload);
    $result = zulip_queue_ticket_notification($pdo, $context);
    $respond(202, [
        'ok' => true,
        'queued' => $result['queued'],
        'duplicate' => $result['duplicate'],
        'ticket_id' => $result['ticket_id'],
        'job_id' => $result['job_id'],
    ]);
} catch (Throwable $exception) {
    zulip_set_last_error($pdo, $exception->getMessage());
    error_log('zulip webhook error: ' . $exception->getMessage());
    $respond(503, ['ok' => false, 'error' => 'No se pudo encolar la notificación de Zulip.']);
}
