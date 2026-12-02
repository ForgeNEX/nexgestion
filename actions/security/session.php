<?php

declare(strict_types=1);

require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../helpers.php';
require_once __DIR__ . '/../../auth.php';
require_once __DIR__ . '/../../src/Security/SecurityPolicy.php';

use App\Security\SecurityPolicy;

if (!function_exists('security_session_json_response')) {
    /**
     * @param array<string, mixed> $payload
     */
    function security_session_json_response(int $status, array $payload): void
    {
        if ($status >= 400 && function_exists('crm_error_render') && !crm_error_wants_json()) {
            crm_error_render($status, [
                'code' => (string) ($payload['code'] ?? 'session_error'),
                'description' => (string) ($payload['error'] ?? ''),
            ]);
        }

        if ($status >= 400) {
            $requestId = crm_error_request_id();
            $correlationId = trim((string) ($_SERVER['HTTP_X_CORRELATION_ID'] ?? ''));
            $correlationId = preg_replace('/[\x00-\x1F\x7F]/u', '', $correlationId) ?: $requestId;
            $correlationId = mb_substr($correlationId, 0, 120, 'UTF-8');
            $payload['message'] = trim((string) ($payload['message'] ?? $payload['error'] ?? ''));
            $payload['request_id'] = $requestId;
            $payload['correlation_id'] = $correlationId;
            header('X-Request-Id: ' . $requestId);
            header('X-Correlation-Id: ' . $correlationId);
        }
        http_response_code($status);
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

$method = strtoupper(trim((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')));
if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    security_session_json_response(405, [
        'ok' => false,
        'authenticated' => false,
        'error' => 'Método no permitido.',
    ]);
}

auth_start_session(true);
$policy = SecurityPolicy::load($pdo);
$sessionUserIdBeforeAuth = (int) ($_SESSION['user_id'] ?? 0);
$sessionStateBeforeAuth = SecurityPolicy::sessionState($policy);
$currentUser = auth_get_current_user($pdo);
$authenticatedUserId = is_array($currentUser) ? (int) ($currentUser['id'] ?? 0) : 0;
if (!is_array($currentUser) || $authenticatedUserId <= 0) {
    $expiredByIdlePolicy = $sessionUserIdBeforeAuth > 0
        && ($sessionStateBeforeAuth['expired'] ?? false) === true;
    security_session_json_response(401, [
        'ok' => false,
        'authenticated' => false,
        'code' => $expiredByIdlePolicy ? 'idle_timeout_expired' : 'unauthenticated',
        'error' => $expiredByIdlePolicy
            ? 'La sesión ha caducado por inactividad.'
            : 'La sesión ha caducado.',
        'redirect_url' => app_path('login.php'),
    ]);
}

if ($method === 'GET') {
    $state = SecurityPolicy::sessionState($policy);
    if (($state['expired'] ?? false) === true) {
        auth_logout($pdo);
        security_session_json_response(401, [
            'ok' => false,
            'authenticated' => false,
            'code' => 'idle_timeout_expired',
            'error' => 'La sesión ha caducado por inactividad.',
            'redirect_url' => app_path('login.php'),
        ]);
    }
} else {
    $contentType = strtolower(trim((string) ($_SERVER['CONTENT_TYPE'] ?? ($_SERVER['HTTP_CONTENT_TYPE'] ?? ''))));
    $contentType = trim((string) strtok($contentType, ';'));
    if ($contentType !== 'application/json') {
        security_session_json_response(415, [
            'ok' => false,
            'authenticated' => true,
            'error' => 'El keepalive requiere contenido JSON.',
        ]);
    }

    $rawBody = (string) file_get_contents('php://input');
    $payload = json_decode($rawBody, true);
    if (!is_array($payload) || strtolower(trim((string) ($payload['action'] ?? ''))) !== 'keepalive') {
        security_session_json_response(400, [
            'ok' => false,
            'authenticated' => true,
            'error' => 'Acción de sesión inválida.',
        ]);
    }

    $csrfToken = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($payload['_csrf'] ?? ''));
    if (!app_verify_same_origin_request() || !app_csrf_validate($csrfToken)) {
        security_session_json_response(403, [
            'ok' => false,
            'authenticated' => true,
            'error' => 'Token de seguridad inválido.',
        ]);
    }

    // auth_get_current_user() intentionally used read_and_close. Re-open the
    // same session and keep its lock while identity, deadline, and refresh are
    // evaluated so a concurrent logout/expiry cannot be revived from stale
    // pre-lock state.
    auth_start_session();
    $lockedSessionUserId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
    if ($lockedSessionUserId !== $authenticatedUserId) {
        auth_logout($pdo);
        security_session_json_response(401, [
            'ok' => false,
            'authenticated' => false,
            'code' => 'session_identity_changed',
            'error' => 'La sesión ya no corresponde al usuario autenticado.',
            'redirect_url' => app_path('login.php'),
        ]);
    }

    $policy = SecurityPolicy::load($pdo);
    $state = SecurityPolicy::sessionState($policy);
    if (($state['expired'] ?? false) === true) {
        auth_logout($pdo);
        security_session_json_response(401, [
            'ok' => false,
            'authenticated' => false,
            'code' => 'idle_timeout_expired',
            'error' => 'La sesión ha caducado por inactividad.',
            'redirect_url' => app_path('login.php'),
        ]);
    }

    // This is the only request that intentionally advances inactivity state.
    SecurityPolicy::refreshDeliberateActivity();
    $state = SecurityPolicy::sessionState($policy);
    // Persist before the response leaves this endpoint and release the lock.
    session_write_close();
}

security_session_json_response(200, [
    'ok' => true,
    'authenticated' => true,
    'policy' => SecurityPolicy::browserPolicy($policy),
    'session' => [
        'active' => (bool) ($state['active'] ?? false),
        'last_activity_at' => $state['last_activity_at'] ?? null,
        'deadline_at' => $state['deadline_at'] ?? null,
        'server_now' => (int) ($state['server_now'] ?? time()),
    ],
]);
