<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/../Mail/smtp_mailer.php';
require_once __DIR__ . '/../Mail/system_mail_template.php';
require_once __DIR__ . '/password_reset.php';
require_once __DIR__ . '/client_portal_accounts.php';
require_once __DIR__ . '/../../helpers.php';

function invite_normalize_type(string $type): string
{
    $type = strtolower(trim($type));
    return $type === 'invite_client' ? 'invite_client' : 'invite_staff';
}

function invite_find_token(PDO $pdo, string $token): ?array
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

    $type = strtolower(trim((string) ($row['account_type'] ?? '')));
    if (!in_array($type, ['invite_staff', 'invite_client'], true)) {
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

    return [
        'id' => (int) ($row['id'] ?? 0),
        'account_type' => $type,
        'user_id' => $row['user_id'] !== null ? (int) $row['user_id'] : null,
        'client_id' => $row['client_id'] !== null ? (int) $row['client_id'] : null,
        'email' => (string) ($row['email'] ?? ''),
        'expires_at' => $expiresAt,
    ];
}

function invite_create_token(PDO $pdo, string $type, ?int $userId, ?int $clientId, string $email): array
{
    $type = invite_normalize_type($type);
    $token = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $token);
    $expiresAt = date('Y-m-d H:i:s', time() + (72 * 3600));

    if ($type === 'invite_staff') {
        $invalidate = $pdo->prepare('UPDATE password_reset_tokens SET used_at = CURRENT_TIMESTAMP WHERE used_at IS NULL AND account_type = :type AND user_id = :id');
        $invalidate->execute([':type' => 'invite_staff', ':id' => (int) $userId]);
    } else {
        $invalidate = $pdo->prepare('UPDATE password_reset_tokens SET used_at = CURRENT_TIMESTAMP WHERE used_at IS NULL AND account_type = :type AND client_id = :id');
        $invalidate->execute([':type' => 'invite_client', ':id' => (int) $clientId]);
    }

    $insert = $pdo->prepare('
        INSERT INTO password_reset_tokens (account_type, user_id, client_id, email, token_hash, expires_at, created_at)
        VALUES (:account_type, :user_id, :client_id, :email, :token_hash, :expires_at, CURRENT_TIMESTAMP)
    ');
    $insert->execute([
        ':account_type' => $type,
        ':user_id' => $type === 'invite_staff' ? (int) $userId : null,
        ':client_id' => $type === 'invite_client' ? (int) $clientId : null,
        ':email' => trim($email),
        ':token_hash' => $tokenHash,
        ':expires_at' => $expiresAt,
    ]);

    return ['token' => $token, 'token_hash' => $tokenHash, 'expires_at' => $expiresAt];
}

function invite_send_email(PDO $pdo, string $type, string $name, string $email, string $token): array
{
    $url = password_reset_build_url($pdo, 'invite_accept.php?token=' . urlencode($token));
    if ($url === null) {
        return ['ok' => false, 'error' => 'No se pudo construir la URL de invitación.'];
    }

    $label = $type === 'invite_staff' ? 'usuario interno' : 'cliente';
    $subject = 'Invitación de acceso - ' . APP_NAME;
    $text = implode("\n", [
        'Hola ' . $name,
        '',
        'Has recibido una invitación para activar tu cuenta de ' . $label . '.',
        'Completa tus datos y define tu contraseña aquí:',
        $url,
        '',
        'Este enlace caduca en 72 horas.',
    ]);

    $html = system_mail_render($pdo, [
        'eyebrow' => $type === 'invite_staff' ? 'Invitación staff' : 'Invitación cliente',
        'title' => 'Completa tu registro',
        'lead' => 'Hemos preparado una invitación para activar tu acceso en ' . APP_NAME . '.',
        'accent' => '#16a34a',
        'accent_soft' => '#f0fdf4',
        'cta_label' => 'Completar registro',
        'cta_url' => $url,
        'summary_rows' => [
            ['label' => 'Invitado', 'value' => $name !== '' ? $name : $email],
            ['label' => 'Cuenta', 'value' => $email],
            ['label' => 'Validez del enlace', 'value' => '72 horas'],
        ],
        'sections' => [[
            'title' => 'Siguiente paso',
            'content_html' => '<p style="margin:0;">Accede al formulario para completar tus datos y definir la contraseña inicial.</p>'
                . '<p style="margin:12px 0 0 0;"><a href="' . system_mail_escape($url) . '">' . system_mail_escape($url) . '</a></p>',
        ]],
        'footer_text' => 'Si no esperabas esta invitación, puedes ignorar este correo.',
    ]);

    return smtp_mailer_transactional_send($pdo, $email, $subject, $text, $html, $name);
}

function invite_issue_staff(PDO $pdo, string $email, int $groupId): array
{
    $email = trim($email);
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Debes indicar un email válido.'];
    }
    if ($groupId <= 0) {
        return ['ok' => false, 'error' => 'Debes seleccionar un grupo para el usuario invitado.'];
    }

    $groupStmt = $pdo->prepare('SELECT id FROM groups WHERE id = :id LIMIT 1');
    $groupStmt->execute([':id' => $groupId]);
    if (!$groupStmt->fetchColumn()) {
        return ['ok' => false, 'error' => 'El grupo seleccionado no existe.'];
    }

    $check = $pdo->prepare('SELECT id FROM users WHERE LOWER(email)=LOWER(:email) LIMIT 1');
    $check->execute([':email' => $email]);
    if ($check->fetchColumn()) {
        return ['ok' => false, 'error' => 'Ya existe un usuario con ese email.'];
    }

    $nameBase = trim((string) strstr($email, '@', true));
    $name = $nameBase !== '' ? $nameBase : 'Nuevo usuario';
    $avatar = user_avatar_catalog_choice('', '', $email !== '' ? $email : $name);

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('INSERT INTO users (group_id, name, email, avatar_style, avatar_seed, password_hash, status) VALUES (:group_id, :name, :email, :avatar_style, :avatar_seed, :password_hash, :status)');
        $stmt->execute([
            ':group_id' => $groupId,
            ':name' => $name,
            ':email' => $email,
            ':avatar_style' => (string) ($avatar['style'] ?? 'identicon'),
            ':avatar_seed' => (string) ($avatar['seed'] ?? 'default-user'),
            ':password_hash' => password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT),
            ':status' => 'inactive',
        ]);
        $userId = (int) $pdo->lastInsertId();

        if ($userId > 0) {
            if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
                $stmtSetting = $pdo->prepare("
                    INSERT INTO user_settings (user_id, setting_key, setting_value, created_at, updated_at)
                    VALUES (:user_id, 'sidebar_style', 'clickup', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                    ON CONFLICT(user_id, setting_key) DO UPDATE SET
                        setting_value = excluded.setting_value,
                        updated_at = CURRENT_TIMESTAMP
                ");
                $stmtSetting->execute([':user_id' => $userId]);
            } else {
                $stmtSetting = $pdo->prepare("
                    INSERT INTO user_settings (user_id, setting_key, setting_value, created_at, updated_at)
                    VALUES (:user_id, 'sidebar_style', 'clickup', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                    ON DUPLICATE KEY UPDATE
                        setting_value = VALUES(setting_value),
                        updated_at = CURRENT_TIMESTAMP
                ");
                $stmtSetting->execute([':user_id' => $userId]);
            }
        }

        $tokenData = invite_create_token($pdo, 'invite_staff', $userId, null, $email);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'error' => 'No se pudo preparar la invitación de usuario.'];
    }

    $send = invite_send_email($pdo, 'invite_staff', $name, $email, (string) $tokenData['token']);
    if (!($send['ok'] ?? false)) {
        return ['ok' => false, 'error' => (string) ($send['error'] ?? 'No se pudo enviar el correo de invitación.')];
    }

    return ['ok' => true, 'error' => null];
}

function invite_issue_client(PDO $pdo, string $email): array
{
    $email = trim($email);
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Debes indicar un email válido.'];
    }

    $check = $pdo->prepare('SELECT id, name, client_type, lifecycle_stage FROM clients WHERE LOWER(email)=LOWER(:email) LIMIT 1');
    $check->execute([':email' => $email]);
    $existingClient = $check->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($existingClient !== null
        && (strtolower(trim((string) ($existingClient['client_type'] ?? ''))) !== 'persona'
            || strtolower(trim((string) ($existingClient['lifecycle_stage'] ?? ''))) !== 'cliente')) {
        return ['ok' => false, 'error' => 'El cliente existente no es una persona activa para el portal.'];
    }
    $nameBase = trim((string) strstr($email, '@', true));
    $name = trim((string) ($existingClient['name'] ?? ''));
    if ($name === '') {
        $name = $nameBase !== '' ? $nameBase : 'Nuevo cliente';
    }

    $pdo->beginTransaction();
    try {
        $clientId = (int) ($existingClient['id'] ?? 0);
        if ($clientId <= 0) {
            $stmt = $pdo->prepare("INSERT INTO clients (name, client_type, lifecycle_stage, email) VALUES (:name, 'persona', 'cliente', :email)");
            $stmt->execute([':name' => $name, ':email' => $email]);
            $clientId = (int) $pdo->lastInsertId();
        }

        client_portal_sync_accounts_from_clients($pdo, $clientId);

        $tokenData = invite_create_token($pdo, 'invite_client', null, $clientId, $email);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'error' => 'No se pudo preparar la invitación de cliente.'];
    }

    $send = invite_send_email($pdo, 'invite_client', $name, $email, (string) $tokenData['token']);
    if (!($send['ok'] ?? false)) {
        return ['ok' => false, 'error' => (string) ($send['error'] ?? 'No se pudo enviar el correo de invitación.')];
    }

    return ['ok' => true, 'error' => null];
}

function invite_consume(PDO $pdo, string $token, array $payload): array
{
    $tokenData = invite_find_token($pdo, $token);
    if ($tokenData === null) {
        return ['ok' => false, 'error' => 'El enlace no es válido o ya caducó.'];
    }

    $type = (string) ($tokenData['account_type'] ?? 'invite_staff');
    $name = trim((string) ($payload['name'] ?? ''));
    $firstName = trim((string) ($payload['first_name'] ?? ''));
    $lastName1 = trim((string) ($payload['last_name1'] ?? ''));
    $lastName2 = trim((string) ($payload['last_name2'] ?? ''));
    $birthDate = trim((string) ($payload['birth_date'] ?? ''));
    if ($name === '') {
        $name = trim(implode(' ', array_filter([$firstName, $lastName1, $lastName2], static fn (string $v): bool => $v !== '')));
    }
    $password = (string) ($payload['password'] ?? '');
    $passwordConfirm = (string) ($payload['password_confirm'] ?? '');

    if ($name === '') {
        return ['ok' => false, 'error' => 'El nombre es obligatorio.'];
    }
    if ($password === '' || $passwordConfirm === '' || $password !== $passwordConfirm) {
        return ['ok' => false, 'error' => 'Las contraseñas son obligatorias y deben coincidir.'];
    }
    if (mb_strlen($password) < 8) {
        return ['ok' => false, 'error' => 'La contraseña debe tener al menos 8 caracteres.'];
    }
    if ($birthDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $birthDate)) {
        return ['ok' => false, 'error' => 'La fecha de nacimiento no es válida.'];
    }

    $tokenHash = hash('sha256', trim($token));
    $passwordHash = password_hash($password, PASSWORD_DEFAULT);

    $pdo->beginTransaction();
    try {
        if ($type === 'invite_staff') {
            $userId = (int) ($tokenData['user_id'] ?? 0);
            if ($userId <= 0) {
                throw new RuntimeException('Invitación de usuario inválida.');
            }
            $stmt = $pdo->prepare('UPDATE users SET name=:name, document_id=:document_id, address=:address, password_hash=:password_hash, status=:status WHERE id=:id');
            $stmt->execute([
                ':name' => $name,
                ':document_id' => (($payload['document_id'] ?? '') !== '') ? strtoupper(trim((string) $payload['document_id'])) : null,
                ':address' => (($payload['address'] ?? '') !== '') ? trim((string) $payload['address']) : null,
                ':password_hash' => $passwordHash,
                ':status' => 'active',
                ':id' => $userId,
            ]);
        } else {
            $clientId = (int) ($tokenData['client_id'] ?? 0);
            if ($clientId <= 0) {
                throw new RuntimeException('Invitación de cliente inválida.');
            }
            $stmt = $pdo->prepare('UPDATE clients SET name=:name, first_name=:first_name, last_name1=:last_name1, last_name2=:last_name2, birth_date=:birth_date, dni=:dni, address=:address, zip_code=:zip_code, city=:city, province=:province, phone=:phone WHERE id=:id');
            $stmt->execute([
                ':name' => $name,
                ':first_name' => $firstName !== '' ? $firstName : null,
                ':last_name1' => $lastName1 !== '' ? $lastName1 : null,
                ':last_name2' => $lastName2 !== '' ? $lastName2 : null,
                ':birth_date' => $birthDate !== '' ? $birthDate : null,
                ':dni' => (($payload['dni'] ?? '') !== '') ? trim((string) $payload['dni']) : null,
                ':address' => (($payload['address'] ?? '') !== '') ? trim((string) $payload['address']) : null,
                ':zip_code' => (($payload['zip_code'] ?? '') !== '') ? trim((string) $payload['zip_code']) : null,
                ':city' => (($payload['city'] ?? '') !== '') ? trim((string) $payload['city']) : null,
                ':province' => (($payload['province'] ?? '') !== '') ? trim((string) $payload['province']) : null,
                ':phone' => (($payload['phone'] ?? '') !== '') ? trim((string) $payload['phone']) : null,
                ':id' => $clientId,
            ]);
            $portalRes = client_portal_set_manual_password($pdo, $clientId, $password);
            if (!($portalRes['ok'] ?? false)) {
                throw new RuntimeException((string) ($portalRes['error'] ?? 'No se pudo guardar contraseña del portal.'));
            }
        }

        $invalidate = $pdo->prepare('UPDATE password_reset_tokens SET used_at = CURRENT_TIMESTAMP WHERE token_hash=:token_hash AND used_at IS NULL');
        $invalidate->execute([':token_hash' => $tokenHash]);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'error' => $e->getMessage()];
    }

    return ['ok' => true, 'account_type' => $type];
}
