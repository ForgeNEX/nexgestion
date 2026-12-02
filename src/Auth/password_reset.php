<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// src/Auth/password_reset.php - recuperación de contraseña para staff y portal cliente

require_once __DIR__ . '/../Audit/audit.php';
require_once __DIR__ . '/../Mail/smtp_mailer.php';
require_once __DIR__ . '/../Mail/system_mail_template.php';
require_once dirname(__DIR__, 2) . '/helpers.php';

function password_reset_log_mail_event(string $level, string $message, array $context = []): void
{
    if (function_exists('app_log')) {
        try {
            app_log()->log($level, $message, $context);
            return;
        } catch (Throwable) {
        }
    }

    $suffix = $context !== [] ? ' | ' . json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '';
    error_log('[password-reset][' . strtoupper($level) . '] ' . $message . $suffix);
}

function password_reset_normalize_type(string $type): string
{
    $type = strtolower(trim($type));
    return $type === 'client' ? 'client' : 'staff';
}

function password_reset_base_url(PDO $pdo): ?string
{
    return app_public_base_url($pdo);
}

function password_reset_build_url(PDO $pdo, string $pathWithQuery): ?string
{
    $url = app_absolute_url($pathWithQuery, $pdo);
    return $url !== '' ? $url : null;
}

function password_reset_find_account(PDO $pdo, string $type, string $email): ?array
{
    $type = password_reset_normalize_type($type);
    $email = trim($email);
    if ($email === '') {
        return null;
    }

    if ($type === 'staff') {
        $ssoOnlyClause = function_exists('column_exists') && column_exists($pdo, (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME), 'users', 'forgenex_sso_only')
            ? 'AND forgenex_sso_only = 0' : '';
        $stmt = $pdo->prepare('
            SELECT id AS account_id, name AS account_name, email AS account_email
            FROM users
            WHERE LOWER(email) = LOWER(:email)
              AND status = :status
              ' . $ssoOnlyClause . '
            LIMIT 1
        ');
        $stmt->execute([
            ':email' => $email,
            ':status' => 'active',
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }
        return [
            'type' => 'staff',
            'user_id' => (int) ($row['account_id'] ?? 0),
            'client_id' => null,
            'name' => (string) ($row['account_name'] ?? ''),
            'email' => (string) ($row['account_email'] ?? ''),
        ];
    }

    $stmt = $pdo->prepare('
        SELECT
            c.id AS account_id,
            c.name AS account_name,
            a.login_email AS account_email
        FROM client_portal_accounts a
        INNER JOIN clients c ON c.id = a.client_id
        WHERE LOWER(a.login_email) = LOWER(:email)
          AND a.is_active = 1
          AND LOWER(c.lifecycle_stage) = :cliente
        LIMIT 1
    ');
    $stmt->execute([
        ':email' => $email,
        ':cliente' => 'cliente',
    ]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        return null;
    }
    return [
        'type' => 'client',
        'user_id' => null,
        'client_id' => (int) ($row['account_id'] ?? 0),
        'name' => (string) ($row['account_name'] ?? ''),
        'email' => (string) ($row['account_email'] ?? ''),
    ];
}

function password_reset_request(PDO $pdo, string $type, string $email, bool $isWelcome = false): array
{
    $type = password_reset_normalize_type($type);
    $account = password_reset_find_account($pdo, $type, $email);
    if ($account === null) {
        password_reset_log_mail_event('info', 'Solicitud de recuperación ignorada: cuenta inexistente o inactiva.', [
            'type' => $type,
            'email' => $email,
        ]);
        audit_write($pdo, [
            'actor_type' => $type === 'staff' ? 'staff' : 'client',
            'actor_label' => mb_substr($email, 0, 190),
            'event_type' => 'auth',
            'event_name' => $type === 'staff' ? 'staff.password_reset.request.unknown' : 'client.password_reset.request.unknown',
            'resource_type' => $type === 'staff' ? 'users' : 'clients',
        ]);
        return ['ok' => true, 'sent' => false];
    }

    $token = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $token);
    $expiresAt = date('Y-m-d H:i:s', time() + 3600);

    $pdo->beginTransaction();
    try {
        if ($type === 'staff') {
            $invalidate = $pdo->prepare('
                UPDATE password_reset_tokens
                SET used_at = CURRENT_TIMESTAMP
                WHERE used_at IS NULL
                  AND account_type = :account_type
                  AND user_id = :user_id
            ');
            $invalidate->execute([
                ':account_type' => 'staff',
                ':user_id' => (int) ($account['user_id'] ?? 0),
            ]);
        } else {
            $invalidate = $pdo->prepare('
                UPDATE password_reset_tokens
                SET used_at = CURRENT_TIMESTAMP
                WHERE used_at IS NULL
                  AND account_type = :account_type
                  AND client_id = :client_id
            ');
            $invalidate->execute([
                ':account_type' => 'client',
                ':client_id' => (int) ($account['client_id'] ?? 0),
            ]);
        }

        $insert = $pdo->prepare('
            INSERT INTO password_reset_tokens (
                account_type,
                user_id,
                client_id,
                email,
                token_hash,
                expires_at,
                created_at
            ) VALUES (
                :account_type,
                :user_id,
                :client_id,
                :email,
                :token_hash,
                :expires_at,
                CURRENT_TIMESTAMP
            )
        ');
        $insert->execute([
            ':account_type' => $type,
            ':user_id' => $type === 'staff' ? (int) ($account['user_id'] ?? 0) : null,
            ':client_id' => $type === 'client' ? (int) ($account['client_id'] ?? 0) : null,
            ':email' => (string) ($account['email'] ?? ''),
            ':token_hash' => $tokenHash,
            ':expires_at' => $expiresAt,
        ]);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'sent' => false, 'error' => 'No se pudo generar el token de recuperación.'];
    }

    $resetUrl = password_reset_build_url($pdo, 'reset_password.php?token=' . urlencode($token));
    if ($resetUrl === null) {
        password_reset_log_mail_event('error', 'No se pudo construir la URL de recuperación.', [
            'type' => $type,
            'email' => (string) ($account['email'] ?? ''),
        ]);
        return ['ok' => false, 'sent' => false, 'error' => 'No se pudo construir la URL de recuperación.'];
    }

    $subject = ($isWelcome && $type === 'client' ? 'Bienvenido al portal - ' : 'Recuperación de contraseña - ') . APP_NAME;
    $accountLabel = $type === 'staff' ? 'staff' : 'portal de cliente';
    $introText = $isWelcome && $type === 'client'
        ? 'Tu cuenta de cliente ya está disponible. Usa este enlace seguro para confirmar o cambiar tu contraseña y acceder al portal.'
        : 'Has solicitado restablecer la contraseña de tu cuenta de ' . $accountLabel . '.';
    $closingText = $isWelcome && $type === 'client'
        ? 'Si no esperabas esta invitación, puedes ignorar este correo.'
        : 'Si no solicitaste este cambio, ignora este correo.';
    $text = implode("\n", [
        'Hola ' . ((string) ($account['name'] ?? '')),
        '',
        $introText,
        'Enlace seguro (válido 60 minutos):',
        $resetUrl,
        '',
        $closingText,
    ]);

    $buttonLabel = $isWelcome && $type === 'client' ? 'Configurar acceso' : 'Restablecer contraseña';
    $html = system_mail_render($pdo, [
        'eyebrow' => $type === 'staff' ? 'Acceso staff' : 'Portal clientes',
        'title' => $isWelcome && $type === 'client' ? 'Configura tu acceso' : 'Recuperación de contraseña',
        'lead' => $introText,
        'accent' => '#f97316',
        'accent_soft' => '#fff7ed',
        'cta_label' => $buttonLabel,
        'cta_url' => $resetUrl,
        'summary_rows' => [
            ['label' => 'Cuenta', 'value' => (string) ($account['email'] ?? '')],
            ['label' => 'Perfil', 'value' => $accountLabel],
            ['label' => 'Validez del enlace', 'value' => '60 minutos'],
        ],
        'sections' => [[
            'title' => 'Acción requerida',
            'content_html' => '<p style="margin:0;">Hola <strong>' . system_mail_escape((string) ($account['name'] ?? '')) . '</strong>,</p>'
                . '<p style="margin:12px 0 0 0;">Pulsa el botón para continuar. Si no esperabas este correo, puedes ignorarlo con seguridad.</p>'
                . '<p style="margin:12px 0 0 0;"><a href="' . system_mail_escape($resetUrl) . '">' . system_mail_escape($resetUrl) . '</a></p>',
        ]],
        'footer_text' => $closingText,
    ]);

    try {
        $sent = smtp_mailer_transactional_send(
            $pdo,
            (string) ($account['email'] ?? ''),
            $subject,
            $text,
            $html,
            (string) ($account['name'] ?? '')
        );
    } catch (Throwable $e) {
        $sent = [
            'ok' => false,
            'error' => $e->getMessage() !== '' ? $e->getMessage() : 'No se pudo encolar el correo de recuperación.',
        ];
    }
    if (!($sent['ok'] ?? false)) {
        password_reset_log_mail_event('error', 'No se pudo encolar el correo de recuperación.', [
            'type' => $type,
            'email' => (string) ($account['email'] ?? ''),
            'subject' => $subject,
            'error' => (string) ($sent['error'] ?? 'unknown'),
        ]);
        try {
            $invalidateSent = $pdo->prepare('UPDATE password_reset_tokens SET used_at = CURRENT_TIMESTAMP WHERE token_hash = :token_hash');
            $invalidateSent->execute([':token_hash' => $tokenHash]);
        } catch (Throwable $e) {
            // ignora error de rollback lógico.
        }
        return ['ok' => false, 'sent' => false, 'error' => (string) ($sent['error'] ?? 'No se pudo enviar el correo de recuperación.')];
    }

    password_reset_log_mail_event('info', 'Correo de recuperación encolado.', [
        'type' => $type,
        'email' => (string) ($account['email'] ?? ''),
        'subject' => $subject,
        'job_id' => (int) ($sent['job_id'] ?? 0),
        'queue' => (string) ($sent['queue'] ?? 'email'),
    ]);

    audit_write($pdo, [
        'actor_type' => $type === 'staff' ? 'staff' : 'client',
        'actor_user_id' => $type === 'staff' ? (int) ($account['user_id'] ?? 0) : null,
        'actor_client_id' => $type === 'client' ? (int) ($account['client_id'] ?? 0) : null,
        'actor_label' => (string) ($account['email'] ?? ''),
        'event_type' => 'auth',
        'event_name' => $type === 'staff' ? 'staff.password_reset.request.sent' : 'client.password_reset.request.sent',
        'resource_type' => $type === 'staff' ? 'users' : 'clients',
        'resource_id' => $type === 'staff'
            ? (string) ((int) ($account['user_id'] ?? 0))
            : (string) ((int) ($account['client_id'] ?? 0)),
    ]);

    return ['ok' => true, 'sent' => true];
}

function password_reset_find_token(PDO $pdo, string $token): ?array
{
    $token = trim($token);
    if ($token === '' || !preg_match('/^[a-f0-9]{64}$/', $token)) {
        return null;
    }
    $hash = hash('sha256', $token);

    $stmt = $pdo->prepare('
        SELECT id, account_type, user_id, client_id, email, expires_at, used_at
        FROM password_reset_tokens
        WHERE token_hash = :token_hash
        LIMIT 1
    ');
    $stmt->execute([':token_hash' => $hash]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        return null;
    }

    $usedAt = trim((string) ($row['used_at'] ?? ''));
    $expiresAt = trim((string) ($row['expires_at'] ?? ''));
    if ($usedAt !== '') {
        return null;
    }
    if ($expiresAt === '' || strtotime($expiresAt) === false || strtotime($expiresAt) < time()) {
        return null;
    }

    $type = password_reset_normalize_type((string) ($row['account_type'] ?? 'staff'));
    return [
        'id' => (int) ($row['id'] ?? 0),
        'account_type' => $type,
        'user_id' => $row['user_id'] !== null ? (int) $row['user_id'] : null,
        'client_id' => $row['client_id'] !== null ? (int) $row['client_id'] : null,
        'email' => (string) ($row['email'] ?? ''),
        'expires_at' => $expiresAt,
    ];
}

function password_reset_consume(PDO $pdo, string $token, string $newPassword): array
{
    $tokenData = password_reset_find_token($pdo, $token);
    if ($tokenData === null) {
        return ['ok' => false, 'error' => 'Token inválido o caducado.'];
    }
    if (strlen($newPassword) < 8) {
        return ['ok' => false, 'error' => 'La contraseña debe tener al menos 8 caracteres.'];
    }

    $hash = hash('sha256', trim($token));
    $accountType = (string) ($tokenData['account_type'] ?? 'staff');
    $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
    $hestiaSyncWarning = '';

    $pdo->beginTransaction();
    try {
        if ($accountType === 'staff') {
            $userId = (int) ($tokenData['user_id'] ?? 0);
            if ($userId <= 0) {
                throw new RuntimeException('Token de staff inválido.');
            }
            $ssoOnlyClause = function_exists('column_exists') && column_exists($pdo, (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME), 'users', 'forgenex_sso_only')
                ? 'AND forgenex_sso_only = 0' : '';
            $updateUser = $pdo->prepare('
                UPDATE users
                SET password_hash = :password_hash
                WHERE id = :id
                  AND status = :status
                  ' . $ssoOnlyClause . '
            ');
            $updateUser->execute([
                ':password_hash' => $passwordHash,
                ':id' => $userId,
                ':status' => 'active',
            ]);
            if ($updateUser->rowCount() < 1) {
                throw new RuntimeException('No se encontró usuario activo para restablecer contraseña.');
            }

            $invalidate = $pdo->prepare('
                UPDATE password_reset_tokens
                SET used_at = CURRENT_TIMESTAMP
                WHERE used_at IS NULL
                  AND account_type = :account_type
                  AND user_id = :user_id
            ');
            $invalidate->execute([
                ':account_type' => 'staff',
                ':user_id' => $userId,
            ]);
        } else {
            $clientId = (int) ($tokenData['client_id'] ?? 0);
            if ($clientId <= 0) {
                throw new RuntimeException('Token de cliente inválido.');
            }
            $updateClient = $pdo->prepare('
                UPDATE client_portal_accounts
                SET password_hash = :password_hash,
                    updated_at = CURRENT_TIMESTAMP
                WHERE client_id = :client_id
                  AND is_active = 1
            ');
            $updateClient->execute([
                ':password_hash' => $passwordHash,
                ':client_id' => $clientId,
            ]);
            if ($updateClient->rowCount() < 1) {
                throw new RuntimeException('No se encontró cuenta activa de portal para restablecer contraseña.');
            }

            $hestiaSyncFile = dirname(__DIR__, 2) . '/modules/hestiacp/lib/password_sync.php';
            if (is_file($hestiaSyncFile)) {
                require_once $hestiaSyncFile;
                if (function_exists('hestia_sync_client_password')) {
                    $syncRes = hestia_sync_client_password($pdo, $clientId, $newPassword);
                    if (!($syncRes['ok'] ?? false) && (int) ($syncRes['failed'] ?? 0) > 0) {
                        $hestiaSyncWarning = (string) ($syncRes['error'] ?? 'No se pudo sincronizar contraseña con Hestia.');
                    }
                }
            }

            $invalidate = $pdo->prepare('
                UPDATE password_reset_tokens
                SET used_at = CURRENT_TIMESTAMP
                WHERE used_at IS NULL
                  AND account_type = :account_type
                  AND client_id = :client_id
            ');
            $invalidate->execute([
                ':account_type' => 'client',
                ':client_id' => $clientId,
            ]);
        }

        $singleInvalidate = $pdo->prepare('
            UPDATE password_reset_tokens
            SET used_at = CURRENT_TIMESTAMP
            WHERE token_hash = :token_hash
              AND used_at IS NULL
        ');
        $singleInvalidate->execute([':token_hash' => $hash]);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'error' => $e->getMessage()];
    }

    audit_write($pdo, [
        'actor_type' => $accountType === 'staff' ? 'staff' : 'client',
        'actor_user_id' => $accountType === 'staff' ? (int) ($tokenData['user_id'] ?? 0) : null,
        'actor_client_id' => $accountType === 'client' ? (int) ($tokenData['client_id'] ?? 0) : null,
        'actor_label' => (string) ($tokenData['email'] ?? ''),
        'event_type' => 'auth',
        'event_name' => $accountType === 'staff' ? 'staff.password_reset.success' : 'client.password_reset.success',
        'resource_type' => $accountType === 'staff' ? 'users' : 'clients',
        'resource_id' => $accountType === 'staff'
            ? (string) ((int) ($tokenData['user_id'] ?? 0))
            : (string) ((int) ($tokenData['client_id'] ?? 0)),
    ]);

    return ['ok' => true, 'account_type' => $accountType, 'warning' => $hestiaSyncWarning];
}
