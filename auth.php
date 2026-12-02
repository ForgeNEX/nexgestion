<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// auth.php - Funciones de autenticación y sesión

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/src/Audit/audit.php';
require_once __DIR__ . '/src/Security/TwoFactorAuth.php';
require_once __DIR__ . '/src/Security/SecurityPolicy.php';
require_once __DIR__ . '/src/Auth/GoogleIdentity.php';

use App\Auth\SessionTracker;
use App\Security\SecurityPolicy;
use App\Security\TwoFactorAuth;

function auth_start_session(bool $readOnly = false): void
{
    if (session_status() === PHP_SESSION_NONE) {
        if ($readOnly) {
            session_start(['read_and_close' => true]);
            return;
        }
        session_start();
    }
}

function auth_attempt_login(PDO $pdo, string $email, string $password): array
{
    $email = trim($email);
    $throttleKey = 'staff|' . strtolower($email) . '|' . auth_client_ip();
    $throttle = auth_check_throttle($throttleKey);
    if (!$throttle['ok']) {
        return ['ok' => false, 'error' => 'Demasiados intentos. Espera ' . (int) ($throttle['wait'] ?? 60) . 's.'];
    }

    if ($email === '' || $password === '') {
        auth_record_failed_attempt($throttleKey);
        return ['ok' => false, 'error' => 'Debes indicar correo y contraseña.'];
    }

    $ssoOnlyColumn = function_exists('column_exists') && column_exists($pdo, (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME), 'users', 'forgenex_sso_only');
    $ssoOnlySelect = $ssoOnlyColumn ? 'forgenex_sso_only' : '0 AS forgenex_sso_only';
    $stmt = $pdo->prepare('
        SELECT id, group_id, name, email, password_hash, status, ' . $ssoOnlySelect . ', twofa_enabled, twofa_secret, twofa_confirmed_at
        FROM users
        WHERE email = :email
        LIMIT 1
    ');
    $stmt->execute([':email' => $email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user || (int) ($user['forgenex_sso_only'] ?? 0) === 1 || !password_verify($password, (string) ($user['password_hash'] ?? ''))) {
        auth_record_failed_attempt($throttleKey);
        audit_log_staff_login_attempt($pdo, $email, false, null);
        return ['ok' => false, 'error' => 'Credenciales inválidas.'];
    }

    if (($user['status'] ?? 'active') !== 'active') {
        auth_record_failed_attempt($throttleKey);
        audit_log_staff_login_attempt($pdo, $email, false, isset($user['id']) ? (int) $user['id'] : null);
        return ['ok' => false, 'error' => 'Usuario inactivo.'];
    }

    if ((int) ($user['group_id'] ?? 0) <= 0) {
        auth_record_failed_attempt($throttleKey);
        audit_log_staff_login_attempt($pdo, $email, false, isset($user['id']) ? (int) $user['id'] : null);
        return ['ok' => false, 'error' => 'El usuario no tiene un grupo asignado. Contacta con un administrador.'];
    }

    $twofaEnabled = (int) ($user['twofa_enabled'] ?? 0) === 1 && trim((string) ($user['twofa_secret'] ?? '')) !== '';
    $policy = SecurityPolicy::load($pdo);
    $requiresEnrollment = SecurityPolicy::isForceStaffTwofaOperational($policy)
        && !SecurityPolicy::hasConfirmedTwofa($user);
    if ($twofaEnabled && !$requiresEnrollment) {
        auth_start_session();
        session_regenerate_id(true);
        $_SESSION['auth_2fa_pending_user_id'] = (int) $user['id'];
        $_SESSION['auth_2fa_pending_email'] = (string) ($user['email'] ?? $email);
        $_SESSION['auth_2fa_pending_until'] = time() + 300;
        return [
            'ok' => false,
            'requires_2fa' => true,
            'pending_email' => (string) ($user['email'] ?? $email),
        ];
    }

    auth_start_user_session($pdo, $user);
    auth_clear_failed_attempts($throttleKey);
    audit_log_staff_login_attempt($pdo, (string) ($user['email'] ?? $email), true, (int) $user['id']);

    return ['ok' => true];
}

function auth_attempt_google_login(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare('SELECT id, group_id, name, email, status, twofa_enabled, twofa_secret, twofa_confirmed_at FROM users WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $userId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$user || ($user['status'] ?? 'active') !== 'active' || (int) ($user['group_id'] ?? 0) <= 0) {
        return ['ok' => false, 'error' => 'La cuenta interna vinculada ya no está disponible.'];
    }
    $requiresEnrollment = SecurityPolicy::isForceStaffTwofaOperational(SecurityPolicy::load($pdo)) && !SecurityPolicy::hasConfirmedTwofa($user);
    if ((int) ($user['twofa_enabled'] ?? 0) === 1 && trim((string) ($user['twofa_secret'] ?? '')) !== '' && !$requiresEnrollment) {
        auth_start_session(); session_regenerate_id(true);
        $_SESSION['auth_2fa_pending_user_id'] = (int) $user['id'];
        $_SESSION['auth_2fa_pending_email'] = (string) $user['email'];
        $_SESSION['auth_2fa_pending_until'] = time() + 300;
        return ['ok' => false, 'requires_2fa' => true, 'pending_email' => (string) $user['email']];
    }
    auth_start_user_session($pdo, $user);
    audit_log_staff_login_attempt($pdo, (string) $user['email'], true, (int) $user['id']);
    return ['ok' => true];
}

function auth_client_ip(): string
{
    $forwarded = trim((string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''));
    if ($forwarded !== '') {
        $parts = array_map('trim', explode(',', $forwarded));
        if (isset($parts[0]) && $parts[0] !== '') {
            return substr($parts[0], 0, 45);
        }
    }
    return substr(trim((string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0')), 0, 45);
}

function auth_check_throttle(string $key): array
{
    $cache = app_cache();
    $attempts = (int) ($cache->get('auth_attempts:' . $key, 0) ?? 0);
    $lockedUntil = (int) ($cache->get('auth_lock:' . $key, 0) ?? 0);
    $now = time();
    if ($lockedUntil > $now) {
        return ['ok' => false, 'wait' => max(1, $lockedUntil - $now)];
    }
    if ($attempts >= 8) {
        $wait = min(900, 30 * max(1, $attempts - 7));
        $cache->set('auth_lock:' . $key, $now + $wait, $wait);
        return ['ok' => false, 'wait' => $wait];
    }
    return ['ok' => true];
}

function auth_record_failed_attempt(string $key): void
{
    $cache = app_cache();
    $attempts = (int) ($cache->get('auth_attempts:' . $key, 0) ?? 0);
    $attempts++;
    $cache->set('auth_attempts:' . $key, $attempts, 900);
}

function auth_clear_failed_attempts(string $key): void
{
    $cache = app_cache();
    $cache->delete('auth_attempts:' . $key);
    $cache->delete('auth_lock:' . $key);
}

function auth_get_pending_2fa(PDO $pdo): ?array
{
    auth_start_session();
    $userId = (int) ($_SESSION['auth_2fa_pending_user_id'] ?? 0);
    $pendingUntil = (int) ($_SESSION['auth_2fa_pending_until'] ?? 0);
    if ($userId <= 0 || $pendingUntil <= time()) {
        auth_clear_pending_2fa();
        return null;
    }

    $stmt = $pdo->prepare('SELECT id, email, twofa_enabled, twofa_secret, twofa_recovery_codes FROM users WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $userId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$row || (int) ($row['twofa_enabled'] ?? 0) !== 1 || trim((string) ($row['twofa_secret'] ?? '')) === '') {
        auth_clear_pending_2fa();
        return null;
    }

    return $row;
}

function auth_verify_pending_2fa(PDO $pdo, string $code, bool $isRecovery = false): array
{
    $pending = auth_get_pending_2fa($pdo);
    if (!$pending) {
        return ['ok' => false, 'error' => 'La verificación 2FA ha expirado. Vuelve a iniciar sesión.'];
    }

    $userId = (int) ($pending['id'] ?? 0);
    if ($userId <= 0) {
        auth_clear_pending_2fa();
        return ['ok' => false, 'error' => 'Sesión 2FA inválida.'];
    }

    if (!$isRecovery) {
        $valid = TwoFactorAuth::verifyTotp((string) ($pending['twofa_secret'] ?? ''), $code);
        if (!$valid) {
            return ['ok' => false, 'error' => 'Código 2FA inválido.'];
        }
    } else {
        $hashedCodes = TwoFactorAuth::decodeJsonCodes((string) ($pending['twofa_recovery_codes'] ?? ''));
        $consume = TwoFactorAuth::consumeRecoveryCode($code, $hashedCodes);
        if (!($consume['ok'] ?? false)) {
            return ['ok' => false, 'error' => 'Código de recuperación inválido.'];
        }
        $stmtCodes = $pdo->prepare('UPDATE users SET twofa_recovery_codes = :codes WHERE id = :id');
        $stmtCodes->execute([
            ':codes' => json_encode($consume['remaining'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ':id' => $userId,
        ]);
    }

    $stmt = $pdo->prepare('SELECT id, group_id, name, email, status FROM users WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $userId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$user || (string) ($user['status'] ?? 'active') !== 'active' || (int) ($user['group_id'] ?? 0) <= 0) {
        auth_clear_pending_2fa();
        return ['ok' => false, 'error' => 'Usuario inválido o inactivo.'];
    }

    auth_start_user_session($pdo, $user);
    auth_clear_pending_2fa();
    audit_log_staff_login_attempt($pdo, (string) ($user['email'] ?? ''), true, (int) ($user['id'] ?? 0));
    return ['ok' => true];
}

function auth_clear_pending_2fa(): void
{
    auth_start_session();
    unset(
        $_SESSION['auth_2fa_pending_user_id'],
        $_SESSION['auth_2fa_pending_email'],
        $_SESSION['auth_2fa_pending_until']
    );
}

function auth_start_user_session(PDO $pdo, array $user): void
{
    auth_start_session();
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) ($user['id'] ?? 0);
    $_SESSION['group_id'] = isset($user['group_id']) ? (int) $user['group_id'] : null;
    $_SESSION['user_name'] = (string) ($user['name'] ?? '');
    $_SESSION['user_email'] = (string) ($user['email'] ?? '');
    SecurityPolicy::initializeSessionActivity();
    auth_clear_pending_2fa();
    SessionTracker::track(
        $pdo,
        (int) ($user['id'] ?? 0),
        session_id(),
        (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
        (string) ($_SERVER['HTTP_USER_AGENT'] ?? '')
    );
}

function auth_logout(?PDO $pdo = null): void
{
    auth_start_session();
    $currentSessionId = session_id();
    if ($pdo instanceof PDO) {
        SessionTracker::forget($pdo, $currentSessionId);
    }
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }

    session_destroy();
}

function auth_get_current_user(PDO $pdo, bool $allowIncompleteTwofa = false): ?array
{
    auth_start_session(true);

    $userId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
    if ($userId <= 0) {
        return null;
    }

    $stmt = $pdo->prepare('
        SELECT users.id, users.group_id, users.name, users.email, users.status, users.avatar_style, users.avatar_seed,
               users.twofa_enabled, users.twofa_secret, users.twofa_confirmed_at, groups.name AS group_name
        FROM users
        LEFT JOIN groups ON users.group_id = groups.id
        WHERE users.id = :id
        LIMIT 1
    ');
    $stmt->execute([':id' => $userId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user || ($user['status'] ?? 'active') !== 'active' || (int) ($user['group_id'] ?? 0) <= 0 || trim((string) ($user['group_name'] ?? '')) === '') {
        auth_logout($pdo);
        return null;
    }

    $policy = SecurityPolicy::load($pdo);
    $sessionState = SecurityPolicy::sessionState($policy);
    if (($sessionState['expired'] ?? false) === true) {
        // Deliberate browser activity is the only operation allowed to move
        // this deadline. Normal protected/background requests cannot revive it.
        auth_logout($pdo);
        return null;
    }

    if (
        !$allowIncompleteTwofa
        && SecurityPolicy::isForceStaffTwofaOperational($policy)
        && !SecurityPolicy::hasConfirmedTwofa($user)
    ) {
        auth_enforce_twofa_enrollment();
        return null;
    }

    SessionTracker::track(
        $pdo,
        (int) $user['id'],
        session_id(),
        (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
        (string) ($_SERVER['HTTP_USER_AGENT'] ?? '')
    );

    return $user;
}

/**
 * Terminates HTTP access to CRM resources for a signed-in staff member who
 * still needs to complete a globally required TOTP enrollment.
 */
function auth_enforce_twofa_enrollment(): void
{
    if (PHP_SAPI === 'cli') {
        // Tests and maintenance scripts can observe the null authentication
        // result without emitting headers or terminating their process.
        return;
    }

    $redirectUrl = app_path('twofa_setup.php');
    $hxRequest = strtolower(trim((string) ($_SERVER['HTTP_HX_REQUEST'] ?? ''))) === 'true';
    $accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
    $scriptPath = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_FILENAME'] ?? ''));
    $isDirectAction = str_contains($scriptPath, '/actions/');
    $isJsonRequest = $isDirectAction
        || str_contains($accept, 'application/json')
        || ((int) ($_GET['ajax'] ?? 0) === 1);

    if ($hxRequest) {
        // HTMX processes HX-Redirect on successful fragment responses; avoid a
        // 3xx response which browsers may follow before HTMX sees the header.
        header('HX-Redirect: ' . $redirectUrl);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Configuración 2FA requerida.';
        exit;
    }

    if ($isJsonRequest) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'ok' => false,
            'authenticated' => false,
            'code' => 'twofa_enrollment_required',
            'error' => 'Debes configurar la autenticación en dos pasos para continuar.',
            'redirect_url' => $redirectUrl,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    header('Location: ' . $redirectUrl);
    exit;
}
