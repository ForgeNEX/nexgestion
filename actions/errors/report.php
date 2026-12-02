<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/helpers.php';
require_once dirname(__DIR__, 2) . '/src/Mail/smtp_mailer.php';

function crm_error_report_json(int $status, array $payload): never
{
    http_response_code($status);
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Content-Type: application/json; charset=utf-8');
    header('X-Request-Id: ' . crm_error_request_id());
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    header('Allow: POST');
    crm_error_report_json(405, ['ok' => false, 'message' => 'Método no permitido.', 'error_code' => 'method_not_allowed']);
}

if (!app_verify_same_origin_request()) {
    crm_error_report_json(403, ['ok' => false, 'message' => 'Solicitud rechazada.', 'error_code' => 'same_origin_required']);
}

$clientIp = app_client_ip();
$rateKey = 'error_report|' . ($clientIp !== '' ? $clientIp : 'unknown');
if (!app_rate_limit_allow($rateKey, 5, 900)) {
    header('Retry-After: 900');
    crm_error_report_json(429, ['ok' => false, 'message' => 'Has alcanzado el límite temporal de reportes.', 'error_code' => 'rate_limited']);
}

$contentLength = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
if ($contentLength > 8192) {
    crm_error_report_json(413, ['ok' => false, 'message' => 'El reporte es demasiado grande.', 'error_code' => 'payload_too_large']);
}

$raw = file_get_contents('php://input');
$payload = is_string($raw) ? json_decode($raw, true) : null;
if (!is_array($payload)) {
    crm_error_report_json(400, ['ok' => false, 'message' => 'El reporte no tiene un formato válido.', 'error_code' => 'invalid_payload']);
}

$requestId = strtolower(trim((string) ($payload['request_id'] ?? '')));
$token = trim((string) ($_SERVER['HTTP_X_ERROR_REPORT_TOKEN'] ?? ''));
if (preg_match('/^[a-f0-9]{8,64}$/', $requestId) !== 1 || !crm_error_validate_report_token($token, $requestId, time())) {
    crm_error_report_json(403, ['ok' => false, 'message' => 'El enlace de reporte ya no es válido. Genera una nueva pantalla de error.', 'error_code' => 'invalid_report_token']);
}

$status = (int) ($payload['status'] ?? 500);
$status = $status >= 400 && $status <= 599 ? $status : 500;
$method = strtoupper(trim((string) ($payload['method'] ?? 'GET')));
$method = preg_match('/^[A-Z]{3,10}$/', $method) === 1 ? $method : 'GET';
$path = (string) (parse_url((string) ($payload['path'] ?? '/'), PHP_URL_PATH) ?? '/');
$path = preg_replace('/[\x00-\x1F\x7F]/u', '', $path) ?: '/';
$path = mb_substr($path, 0, 240, 'UTF-8');
$occurredAt = mb_substr(trim((string) ($payload['occurred_at'] ?? '')), 0, 40, 'UTF-8');
$note = mb_substr(trim((string) ($payload['note'] ?? '')), 0, 600, 'UTF-8');
$reportId = crm_error_request_id();
$recipient = trim((string) (function_exists('app_env') ? app_env('CRM_ERROR_REPORT_RECIPIENT', 'bugs@forgenex.com') : 'bugs@forgenex.com'));

if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
    error_log('[crm-error-report] destinatario interno inválido.');
    crm_error_report_json(503, ['ok' => false, 'message' => 'El canal de soporte no está disponible.', 'error_code' => 'report_channel_unavailable']);
}

$subject = '[NEXGestion] Error ' . $status . ' · ' . $requestId;
$text = implode("\n", [
    'Reporte de error NEXGestion',
    '--------------------------------',
    'ID del reporte: ' . $reportId,
    'ID de solicitud: ' . $requestId,
    'Estado: ' . $status,
    'Operación: ' . $method . ' ' . $path,
    'Hora indicada por el cliente: ' . ($occurredAt !== '' ? $occurredAt : 'no disponible'),
    'IP del reporte: ' . ($clientIp !== '' ? $clientIp : 'no disponible'),
    'User-Agent: ' . mb_substr(trim((string) ($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 255, 'UTF-8'),
    '',
    'Nota de la persona usuaria:',
    $note !== '' ? $note : '(sin nota)',
]);
$htmlEscape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$html = '<h2>Reporte de error NEXGestion</h2><table cellpadding="6" cellspacing="0" border="0">'
    . '<tr><td><strong>ID del reporte</strong></td><td>' . $htmlEscape($reportId) . '</td></tr>'
    . '<tr><td><strong>ID de solicitud</strong></td><td>' . $htmlEscape($requestId) . '</td></tr>'
    . '<tr><td><strong>Estado</strong></td><td>' . $status . '</td></tr>'
    . '<tr><td><strong>Operación</strong></td><td>' . $htmlEscape($method . ' ' . $path) . '</td></tr>'
    . '<tr><td><strong>Hora UTC indicada</strong></td><td>' . $htmlEscape($occurredAt) . '</td></tr>'
    . '</table><p><strong>Nota de la persona usuaria</strong></p><p>' . nl2br($htmlEscape($note !== '' ? $note : '(sin nota)')) . '</p>';

$result = smtp_mailer_send($pdo, $recipient, $subject, $text, $html, 'ForgeNEX Bugs', [
    'headers' => [
        'X-NEXGestion-Error-Id' => $requestId,
        'X-NEXGestion-Report-Id' => $reportId,
    ],
]);

if (!($result['ok'] ?? false)) {
    error_log('[crm-error-report] no se pudo entregar el reporte ' . $reportId . ': ' . (string) ($result['error'] ?? 'smtp_error'));
    crm_error_report_json(503, ['ok' => false, 'message' => 'No se pudo entregar el reporte ahora. Puedes copiar el diagnóstico y compartirlo con soporte.', 'error_code' => 'report_delivery_failed']);
}

crm_error_report_json(200, [
    'ok' => true,
    'message' => 'Reporte enviado al equipo de soporte.',
    'report_id' => $reportId,
]);
