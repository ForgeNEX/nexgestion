<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// portal_auth.php - Autenticación para portal de clientes

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/src/Audit/audit.php';
require_once __DIR__ . '/src/Security/TwoFactorAuth.php';

use App\Security\TwoFactorAuth;

function portal_auth_start_session(bool $readOnly = false): void
{
    if (session_status() === PHP_SESSION_NONE) {
        if ($readOnly) {
            session_start(['read_and_close' => true]);
            return;
        }
        session_start();
    }
}

function portal_auth_set_active_client_context(int $clientId, ?string $name = null, ?string $email = null): void
{
    portal_auth_start_session();
    if ($clientId > 0) {
        $_SESSION['portal_active_client_id'] = $clientId;
        if ($name !== null) {
            $_SESSION['portal_active_client_name'] = $name;
        }
        if ($email !== null) {
            $_SESSION['portal_active_client_email'] = $email;
        }
        return;
    }

    unset(
        $_SESSION['portal_active_client_id'],
        $_SESSION['portal_active_client_name'],
        $_SESSION['portal_active_client_email']
    );
}

function portal_auth_attempt_login(PDO $pdo, string $email, string $password): array
{
    $email = trim($email);
    $throttleKey = 'portal|' . strtolower($email) . '|' . portal_auth_client_ip();
    $throttle = portal_auth_check_throttle($throttleKey);
    if (!($throttle['ok'] ?? false)) {
        return ['ok' => false, 'error' => 'Demasiados intentos. Espera ' . (int) ($throttle['wait'] ?? 60) . 's.'];
    }

    if ($email === '' || $password === '') {
        portal_auth_record_failed_attempt($throttleKey);
        return ['ok' => false, 'error' => 'Debes indicar correo y contraseña.'];
    }

    $stmt = $pdo->prepare('
        SELECT
            a.client_id,
            a.login_email,
            a.password_hash,
            a.is_active,
            a.twofa_enabled,
            a.twofa_secret,
            c.name AS client_name,
            c.email AS client_email,
            c.client_type,
            c.lifecycle_stage
        FROM client_portal_accounts a
        INNER JOIN clients c ON c.id = a.client_id
        WHERE LOWER(a.login_email) = LOWER(:email)
        LIMIT 1
    ');
    $stmt->execute([':email' => $email]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row || !password_verify($password, (string) ($row['password_hash'] ?? ''))) {
        portal_auth_record_failed_attempt($throttleKey);
        audit_log_client_login_attempt($pdo, $email, false, null);
        return ['ok' => false, 'error' => 'Credenciales inválidas.'];
    }

    $clientId = (int) ($row['client_id'] ?? 0);
    $isActive = (int) ($row['is_active'] ?? 0) === 1;
    $isCliente = strtolower(trim((string) ($row['lifecycle_stage'] ?? ''))) === 'cliente';
    $isPersona = strtolower(trim((string) ($row['client_type'] ?? ''))) === 'persona';
    if ($clientId <= 0 || !$isActive || !$isCliente || !$isPersona) {
        portal_auth_record_failed_attempt($throttleKey);
        audit_log_client_login_attempt($pdo, $email, false, $clientId > 0 ? $clientId : null);
        return ['ok' => false, 'error' => 'Cuenta de portal no habilitada para este cliente o representante.'];
    }

    $twofaEnabled = (int) ($row['twofa_enabled'] ?? 0) === 1 && trim((string) ($row['twofa_secret'] ?? '')) !== '';
    if ($twofaEnabled) {
        portal_auth_start_session();
        session_regenerate_id(true);
        $_SESSION['portal_2fa_pending_client_id'] = $clientId;
        $_SESSION['portal_2fa_pending_email'] = (string) ($row['login_email'] ?? $email);
        $_SESSION['portal_2fa_pending_until'] = time() + 300;
        return [
            'ok' => false,
            'requires_2fa' => true,
            'pending_email' => (string) ($row['login_email'] ?? $email),
        ];
    }

    portal_auth_start_client_session($row, $email);
    portal_auth_clear_failed_attempts($throttleKey);

    try {
        $update = $pdo->prepare('UPDATE client_portal_accounts SET last_login_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE client_id = :client_id');
        $update->execute([':client_id' => $clientId]);
    } catch (Throwable $e) {
        error_log('Portal login update failed: ' . $e->getMessage());
    }

    audit_log_client_login_attempt($pdo, $email, true, $clientId);
    return ['ok' => true];
}

function portal_auth_attempt_google_login(PDO $pdo, int $clientId): array
{
    $stmt = $pdo->prepare('SELECT a.client_id,a.login_email,a.is_active,a.twofa_enabled,a.twofa_secret,c.name AS client_name,c.email AS client_email,c.client_type,c.lifecycle_stage FROM client_portal_accounts a INNER JOIN clients c ON c.id=a.client_id WHERE a.client_id=:client_id LIMIT 1');
    $stmt->execute([':client_id' => $clientId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$row || (int) $row['is_active'] !== 1 || strtolower((string) $row['client_type']) !== 'persona' || strtolower((string) $row['lifecycle_stage']) !== 'cliente') {
        return ['ok' => false, 'error' => 'La cuenta de portal vinculada ya no está disponible.'];
    }
    if ((int) ($row['twofa_enabled'] ?? 0) === 1 && trim((string) ($row['twofa_secret'] ?? '')) !== '') {
        portal_auth_start_session(); session_regenerate_id(true);
        $_SESSION['portal_2fa_pending_client_id'] = $clientId;
        $_SESSION['portal_2fa_pending_email'] = (string) $row['login_email'];
        $_SESSION['portal_2fa_pending_until'] = time() + 300;
        return ['ok' => false, 'requires_2fa' => true, 'pending_email' => (string) $row['login_email']];
    }
    portal_auth_start_client_session($row, (string) $row['login_email']);
    $pdo->prepare('UPDATE client_portal_accounts SET last_login_at=CURRENT_TIMESTAMP,updated_at=CURRENT_TIMESTAMP WHERE client_id=:client_id')->execute([':client_id' => $clientId]);
    audit_log_client_login_attempt($pdo, (string) $row['login_email'], true, $clientId);
    return ['ok' => true];
}

function portal_auth_client_ip(): string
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

function portal_auth_check_throttle(string $key): array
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

function portal_auth_record_failed_attempt(string $key): void
{
    $cache = app_cache();
    $attempts = (int) ($cache->get('auth_attempts:' . $key, 0) ?? 0);
    $cache->set('auth_attempts:' . $key, $attempts + 1, 900);
}

function portal_auth_clear_failed_attempts(string $key): void
{
    $cache = app_cache();
    $cache->delete('auth_attempts:' . $key);
    $cache->delete('auth_lock:' . $key);
}

function portal_auth_get_pending_2fa(PDO $pdo): ?array
{
    portal_auth_start_session();
    $clientId = (int) ($_SESSION['portal_2fa_pending_client_id'] ?? 0);
    $pendingUntil = (int) ($_SESSION['portal_2fa_pending_until'] ?? 0);
    if ($clientId <= 0 || $pendingUntil <= time()) {
        portal_auth_clear_pending_2fa();
        return null;
    }

    $stmt = $pdo->prepare('
        SELECT client_id, login_email, twofa_enabled, twofa_secret, twofa_recovery_codes
        FROM client_portal_accounts
        WHERE client_id = :client_id
        LIMIT 1
    ');
    $stmt->execute([':client_id' => $clientId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$row || (int) ($row['twofa_enabled'] ?? 0) !== 1 || trim((string) ($row['twofa_secret'] ?? '')) === '') {
        portal_auth_clear_pending_2fa();
        return null;
    }
    return $row;
}

function portal_auth_verify_pending_2fa(PDO $pdo, string $code, bool $isRecovery = false): array
{
    $pending = portal_auth_get_pending_2fa($pdo);
    if (!$pending) {
        return ['ok' => false, 'error' => 'La verificación 2FA ha expirado. Vuelve a iniciar sesión.'];
    }
    $clientId = (int) ($pending['client_id'] ?? 0);
    if ($clientId <= 0) {
        portal_auth_clear_pending_2fa();
        return ['ok' => false, 'error' => 'Sesión 2FA inválida.'];
    }

    if (!$isRecovery) {
        if (!TwoFactorAuth::verifyTotp((string) ($pending['twofa_secret'] ?? ''), $code)) {
            return ['ok' => false, 'error' => 'Código 2FA inválido.'];
        }
    } else {
        $hashedCodes = TwoFactorAuth::decodeJsonCodes((string) ($pending['twofa_recovery_codes'] ?? ''));
        $consume = TwoFactorAuth::consumeRecoveryCode($code, $hashedCodes);
        if (!($consume['ok'] ?? false)) {
            return ['ok' => false, 'error' => 'Código de recuperación inválido.'];
        }
        $stmtCodes = $pdo->prepare('UPDATE client_portal_accounts SET twofa_recovery_codes = :codes WHERE client_id = :client_id');
        $stmtCodes->execute([
            ':codes' => json_encode($consume['remaining'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ':client_id' => $clientId,
        ]);
    }

    $stmt = $pdo->prepare('
        SELECT
            a.client_id,
            a.login_email,
            a.is_active,
            c.name AS client_name,
            c.email AS client_email,
            c.client_type,
            c.lifecycle_stage
        FROM client_portal_accounts a
        INNER JOIN clients c ON c.id = a.client_id
        WHERE a.client_id = :client_id
        LIMIT 1
    ');
    $stmt->execute([':client_id' => $clientId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$row) {
        portal_auth_clear_pending_2fa();
        return ['ok' => false, 'error' => 'Cuenta de portal no disponible.'];
    }

    portal_auth_start_client_session($row, (string) ($pending['login_email'] ?? ''));
    portal_auth_clear_pending_2fa();
    audit_log_client_login_attempt($pdo, (string) ($row['login_email'] ?? ''), true, $clientId);
    return ['ok' => true];
}

function portal_auth_clear_pending_2fa(): void
{
    portal_auth_start_session();
    unset(
        $_SESSION['portal_2fa_pending_client_id'],
        $_SESSION['portal_2fa_pending_email'],
        $_SESSION['portal_2fa_pending_until']
    );
}

function portal_auth_start_client_session(array $row, string $fallbackEmail): void
{
    $clientId = (int) ($row['client_id'] ?? 0);
    portal_auth_start_session();
    session_regenerate_id(true);
    $_SESSION['portal_client_id'] = $clientId;
    $_SESSION['portal_client_name'] = (string) ($row['client_name'] ?? '');
    $_SESSION['portal_client_email'] = (string) ($row['client_email'] ?? '');
    $_SESSION['portal_login_email'] = (string) ($row['login_email'] ?? $fallbackEmail);
    $_SESSION['portal_representative_client_id'] = $clientId;
    $_SESSION['portal_representative_client_name'] = (string) ($row['client_name'] ?? '');
    $_SESSION['portal_representative_client_email'] = (string) ($row['client_email'] ?? '');
    portal_auth_set_active_client_context(
        $clientId,
        (string) ($row['client_name'] ?? ''),
        (string) ($row['client_email'] ?? '')
    );
    portal_auth_clear_pending_2fa();
}

function portal_auth_login_as_client(PDO $pdo, int $clientId, ?int $impersonatorUserId = null, ?string $impersonatorLabel = null): array
{
    if ($clientId <= 0) {
        return ['ok' => false, 'error' => 'Cliente inválido.'];
    }

    $stmt = $pdo->prepare('
        SELECT
            a.client_id,
            a.login_email,
            a.is_active,
            c.name AS client_name,
            c.email AS client_email,
            c.client_type,
            c.lifecycle_stage
        FROM client_portal_accounts a
        INNER JOIN clients c ON c.id = a.client_id
        WHERE a.client_id = :client_id
        LIMIT 1
    ');
    $stmt->execute([':client_id' => $clientId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        return ['ok' => false, 'error' => 'El cliente no tiene cuenta de portal preparada.'];
    }

    $isActive = (int) ($row['is_active'] ?? 0) === 1;
    $isCliente = strtolower(trim((string) ($row['lifecycle_stage'] ?? ''))) === 'cliente';
    $isPersona = strtolower(trim((string) ($row['client_type'] ?? ''))) === 'persona';
    if (!$isActive || !$isCliente || !$isPersona) {
        return ['ok' => false, 'error' => 'La cuenta de portal no está habilitada para este cliente.'];
    }

    portal_auth_start_session();
    session_regenerate_id(true);
    $_SESSION['portal_client_id'] = (int) ($row['client_id'] ?? 0);
    $_SESSION['portal_client_name'] = (string) ($row['client_name'] ?? '');
    $_SESSION['portal_client_email'] = (string) ($row['client_email'] ?? '');
    $_SESSION['portal_login_email'] = (string) ($row['login_email'] ?? '');
    $_SESSION['portal_representative_client_id'] = (int) ($row['client_id'] ?? 0);
    $_SESSION['portal_representative_client_name'] = (string) ($row['client_name'] ?? '');
    $_SESSION['portal_representative_client_email'] = (string) ($row['client_email'] ?? '');
    portal_auth_set_active_client_context(
        (int) ($row['client_id'] ?? 0),
        (string) ($row['client_name'] ?? ''),
        (string) ($row['client_email'] ?? '')
    );

    if ($impersonatorUserId !== null && $impersonatorUserId > 0) {
        $_SESSION['portal_impersonator_user_id'] = $impersonatorUserId;
        $_SESSION['portal_impersonator_label'] = (string) ($impersonatorLabel ?? '');
    } else {
        unset($_SESSION['portal_impersonator_user_id'], $_SESSION['portal_impersonator_label']);
    }

    return ['ok' => true];
}

function portal_auth_get_current_client(PDO $pdo): ?array
{
    portal_auth_start_session(true);
    $clientId = (int) ($_SESSION['portal_client_id'] ?? 0);
    if ($clientId <= 0) {
        return null;
    }

    $stmt = $pdo->prepare('
        SELECT c.id, c.name, c.email, c.phone, c.client_type, c.lifecycle_stage
        FROM clients c
        INNER JOIN client_portal_accounts a ON a.client_id = c.id
        WHERE c.id = :client_id
          AND a.is_active = 1
        LIMIT 1
    ');
    $stmt->execute([':client_id' => $clientId]);
    $client = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$client) {
        portal_auth_logout($pdo);
        return null;
    }

    if (strtolower(trim((string) ($client['lifecycle_stage'] ?? ''))) !== 'cliente') {
        portal_auth_logout($pdo);
        return null;
    }

    if (strtolower(trim((string) ($client['client_type'] ?? ''))) !== 'persona') {
        portal_auth_logout($pdo);
        return null;
    }

    return $client;
}

function portal_auth_get_active_client(PDO $pdo): ?array
{
    portal_auth_start_session(true);
    $activeClientId = (int) ($_SESSION['portal_active_client_id'] ?? 0);
    if ($activeClientId <= 0) {
        $activeClientId = (int) ($_SESSION['portal_client_id'] ?? 0);
    }
    if ($activeClientId <= 0) {
        return null;
    }

    $stmt = $pdo->prepare('
        SELECT id, name, email, phone, client_type, lifecycle_stage
        FROM clients
        WHERE id = :client_id
          AND lifecycle_stage = :stage
        LIMIT 1
    ');
    $stmt->execute([
        ':client_id' => $activeClientId,
        ':stage' => 'cliente',
    ]);
    $client = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$client) {
        return null;
    }

    return $client;
}

function portal_auth_logout(PDO $pdo): void
{
    portal_auth_start_session();
    $clientId = (int) ($_SESSION['portal_client_id'] ?? 0);
    $clientEmail = (string) ($_SESSION['portal_client_email'] ?? '');
    if ($clientId > 0) {
        audit_log_client_logout($pdo, $clientId, $clientEmail);
    }

    unset(
        $_SESSION['portal_client_id'],
        $_SESSION['portal_client_name'],
        $_SESSION['portal_client_email'],
        $_SESSION['portal_login_email'],
        $_SESSION['portal_representative_client_id'],
        $_SESSION['portal_representative_client_name'],
        $_SESSION['portal_representative_client_email'],
        $_SESSION['portal_active_client_id'],
        $_SESSION['portal_active_client_name'],
        $_SESSION['portal_active_client_email'],
        $_SESSION['portal_company_client_id'],
        $_SESSION['portal_effective_client_id'],
        $_SESSION['portal_impersonator_user_id'],
        $_SESSION['portal_impersonator_label'],
        $_SESSION['portal_2fa_pending_client_id'],
        $_SESSION['portal_2fa_pending_email'],
        $_SESSION['portal_2fa_pending_until'],
        $_SESSION['portal_2fa_setup_secret'],
        $_SESSION['portal_2fa_setup_client_id']
    );
}
