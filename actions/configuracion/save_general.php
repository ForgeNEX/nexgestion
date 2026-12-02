<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/configuracion/save_general.php - Guardar ajustes generales del negocio y SMTP

/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../src/Mail/imap_ticket_ingest.php';
require_once __DIR__ . '/../../src/Mail/smtp_mailer.php';

$businessName = trim((string) ($_POST['business_name'] ?? ''));
$businessLegalName = trim((string) ($_POST['business_legal_name'] ?? ''));
$businessTaxId = trim((string) ($_POST['business_tax_id'] ?? ''));
$businessEmail = trim((string) ($_POST['business_email'] ?? ''));
$businessPhone = trim((string) ($_POST['business_phone'] ?? ''));
$businessWebsite = trim((string) ($_POST['business_website'] ?? ''));
$businessPrivacyPolicyUrl = trim((string) ($_POST['business_privacy_policy_url'] ?? ''));
$businessCountry = trim((string) ($_POST['business_country'] ?? 'España'));
$businessPostalCode = trim((string) ($_POST['business_postal_code'] ?? ''));
$businessAddress = trim((string) ($_POST['business_address'] ?? ''));
if ($businessPostalCode !== '' && !preg_match('/^[\pL\pN][\pL\pN -]{1,11}$/u', $businessPostalCode)) {
    return ['ok' => false, 'error' => 'El código postal del negocio no es válido.'];
}

$smtpHost = trim((string) ($_POST['smtp_host'] ?? ''));
$smtpMode = strtolower(trim((string) ($_POST['smtp_mode'] ?? '')));
$smtpPort = (int) ($_POST['smtp_port'] ?? 587);
$smtpEncryption = strtolower(trim((string) ($_POST['smtp_encryption'] ?? 'tls')));
$smtpUsername = trim((string) ($_POST['smtp_username'] ?? ''));
$smtpPassword = (string) ($_POST['smtp_password'] ?? '');
$smtpFromName = trim((string) ($_POST['smtp_from_name'] ?? ''));
$smtpFromEmail = trim((string) ($_POST['smtp_from_email'] ?? ''));
$imapTestOnly = ((string) ($_POST['imap_test'] ?? '0')) === '1';
$imapEnabled = ((string) ($_POST['imap_enabled'] ?? '0')) === '1' ? '1' : '0';
$imapHost = trim((string) ($_POST['imap_host'] ?? ''));
$imapPort = (int) ($_POST['imap_port'] ?? 993);
$imapEncryption = strtolower(trim((string) ($_POST['imap_encryption'] ?? 'ssl')));
$imapUsername = trim((string) ($_POST['imap_username'] ?? ''));
$imapPassword = (string) ($_POST['imap_password'] ?? '');
$imapMailbox = trim((string) ($_POST['imap_mailbox'] ?? 'INBOX'));
$imapValidateCert = ((string) ($_POST['imap_validate_cert'] ?? '1')) === '1' ? '1' : '0';
$imapPollMinutes = (int) ($_POST['imap_poll_minutes'] ?? 5);
$imapTicketDepartment = trim((string) ($_POST['imap_ticket_department'] ?? 'Soporte'));
$imapTicketPriority = strtolower(trim((string) ($_POST['imap_ticket_priority'] ?? 'normal')));
$imapDefaultOwnerUserId = max(0, (int) ($_POST['imap_default_owner_user_id'] ?? 0));
$imapOwnerRulesJson = trim((string) ($_POST['imap_owner_rules_json'] ?? ''));
$imapMarkSeen = ((string) ($_POST['imap_mark_seen'] ?? '1')) === '1' ? '1' : '0';
$imapMaxPerRun = (int) ($_POST['imap_max_per_run'] ?? 25);
$captchaProvider = strtolower(trim((string) ($_POST['captcha_provider'] ?? 'none')));
$captchaSiteKey = trim((string) ($_POST['captcha_site_key'] ?? ''));
$captchaSecretKey = (string) ($_POST['captcha_secret_key'] ?? '');
$captchaEnforcedStaff = ((string) ($_POST['captcha_enforced_staff'] ?? '0')) === '1' ? '1' : '0';
$captchaEnforcedPortal = ((string) ($_POST['captcha_enforced_portal'] ?? '0')) === '1' ? '1' : '0';
$googleClientSignupEnabled = ((string) ($_POST['google_client_signup_enabled'] ?? '0')) === '1' ? '1' : '0';
$publicRateLimitRead = (int) ($_POST['public_rate_limit_read_per_min'] ?? 180);
$publicRateLimitWrite = (int) ($_POST['public_rate_limit_write_per_min'] ?? 30);
$contractsSignMaxFailedAttempts = (int) ($_POST['contracts_sign_max_failed_attempts'] ?? 5);
$contractsSignRateGetIp = (int) ($_POST['contracts_sign_rate_get_ip'] ?? 80);
$contractsSignRateGetToken = (int) ($_POST['contracts_sign_rate_get_token'] ?? 40);
$contractsSignRatePostToken = (int) ($_POST['contracts_sign_rate_post_token'] ?? 8);
$contractsSignRateWindowSeconds = (int) ($_POST['contracts_sign_rate_window_seconds'] ?? 300);

$logoDelete = ((string) ($_POST['business_logo_delete'] ?? '0')) === '1';

$smtpEnvDefaults = smtp_mailer_env_defaults();
$smtpPlatformAvailable = smtp_mailer_has_platform_defaults($smtpEnvDefaults);
if (!in_array($smtpMode, ['platform', 'custom', 'disabled'], true)) {
    $smtpMode = $smtpPlatformAvailable ? 'platform' : 'disabled';
}

$customSmtpFields = [
    $smtpHost,
    $smtpUsername,
    trim((string) $smtpPassword),
    $smtpFromName,
    $smtpFromEmail,
];
$hasCustomSmtpInput = false;
foreach ($customSmtpFields as $fieldValue) {
    if (trim((string) $fieldValue) !== '') {
        $hasCustomSmtpInput = true;
        break;
    }
}
if ($smtpMode === 'custom' && !$hasCustomSmtpInput) {
    $smtpMode = $smtpPlatformAvailable ? 'platform' : 'disabled';
}

if ($businessEmail !== '' && !filter_var($businessEmail, FILTER_VALIDATE_EMAIL)) {
    return ['ok' => false, 'error' => 'El email del negocio no es válido.'];
}
if ($businessWebsite !== '' && !filter_var($businessWebsite, FILTER_VALIDATE_URL)) {
    return ['ok' => false, 'error' => 'La URL del sitio web no es válida.'];
}
if ($businessPrivacyPolicyUrl !== '' && !filter_var($businessPrivacyPolicyUrl, FILTER_VALIDATE_URL)) {
    return ['ok' => false, 'error' => 'La URL de la política de privacidad no es válida.'];
}

if ($smtpMode === 'platform') {
    if (!$smtpPlatformAvailable) {
        return ['ok' => false, 'error' => 'No hay SMTP de plataforma disponible en este tenant.'];
    }
} elseif ($smtpMode === 'custom') {
    if ($smtpHost === '') {
        return ['ok' => false, 'error' => 'El host SMTP es obligatorio cuando configuras SMTP.'];
    }
    if ($smtpPort < 1 || $smtpPort > 65535) {
        return ['ok' => false, 'error' => 'El puerto SMTP no es válido.'];
    }
    if (!in_array($smtpEncryption, ['none', 'ssl', 'tls'], true)) {
        return ['ok' => false, 'error' => 'El tipo de cifrado SMTP no es válido.'];
    }
    if ($smtpFromEmail === '' || !filter_var($smtpFromEmail, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'El email remitente SMTP no es válido.'];
    }
    if ($smtpFromName === '') {
        return ['ok' => false, 'error' => 'El nombre remitente SMTP es obligatorio.'];
    }
}
if (!in_array($imapEncryption, ['none', 'ssl', 'tls'], true)) {
    return ['ok' => false, 'error' => 'El tipo de cifrado IMAP no es válido.'];
}
if ($imapPort < 1 || $imapPort > 65535) {
    return ['ok' => false, 'error' => 'El puerto IMAP no es válido.'];
}
if ($imapPollMinutes < 1 || $imapPollMinutes > 120) {
    return ['ok' => false, 'error' => 'El intervalo de sondeo IMAP debe estar entre 1 y 120 minutos.'];
}
if ($imapMaxPerRun < 1 || $imapMaxPerRun > 200) {
    return ['ok' => false, 'error' => 'El máximo de correos por ciclo IMAP debe estar entre 1 y 200.'];
}
if (!in_array($imapTicketPriority, ['low', 'normal', 'high', 'urgent'], true)) {
    return ['ok' => false, 'error' => 'La prioridad por defecto de tickets IMAP no es válida.'];
}
if ($imapDefaultOwnerUserId > 0) {
    try {
        $ownerValid = false;
        foreach ([
            'SELECT id FROM users WHERE id = :id AND LOWER(COALESCE(status, \'active\')) = \'active\' LIMIT 1',
            'SELECT id FROM users WHERE id = :id AND COALESCE(is_active, 1) = 1 LIMIT 1',
            'SELECT id FROM users WHERE id = :id LIMIT 1',
        ] as $sql) {
            try {
                $stmtOwner = $pdo->prepare($sql);
                $stmtOwner->execute([':id' => $imapDefaultOwnerUserId]);
                if ((int) ($stmtOwner->fetchColumn() ?: 0) > 0) {
                    $ownerValid = true;
                    break;
                }
            } catch (Throwable) {
                continue;
            }
        }
        if (!$ownerValid) {
            return ['ok' => false, 'error' => 'El responsable IMAP por defecto no es válido o no está activo.'];
        }
    } catch (Throwable) {
        return ['ok' => false, 'error' => 'No se pudo validar el responsable IMAP por defecto.'];
    }
}
if ($imapOwnerRulesJson !== '') {
    try {
        $decodedImapRules = json_decode($imapOwnerRulesJson, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($decodedImapRules)) {
            return ['ok' => false, 'error' => 'Las reglas de responsable IMAP deben ser un array JSON.'];
        }
        foreach ($decodedImapRules as $index => $rule) {
            if (!is_array($rule)) {
                return ['ok' => false, 'error' => 'Cada regla IMAP debe ser un objeto JSON.'];
            }
            $ownerUserId = max(0, (int) ($rule['owner_user_id'] ?? 0));
            if ($ownerUserId <= 0) {
                return ['ok' => false, 'error' => 'Cada regla IMAP necesita `owner_user_id` válido.'];
            }
            $ownerValid = false;
            foreach ([
                'SELECT id FROM users WHERE id = :id AND LOWER(COALESCE(status, \'active\')) = \'active\' LIMIT 1',
                'SELECT id FROM users WHERE id = :id AND COALESCE(is_active, 1) = 1 LIMIT 1',
                'SELECT id FROM users WHERE id = :id LIMIT 1',
            ] as $sql) {
                try {
                    $stmtOwner = $pdo->prepare($sql);
                    $stmtOwner->execute([':id' => $ownerUserId]);
                    if ((int) ($stmtOwner->fetchColumn() ?: 0) > 0) {
                        $ownerValid = true;
                        break;
                    }
                } catch (Throwable) {
                    continue;
                }
            }
            if (!$ownerValid) {
                return ['ok' => false, 'error' => 'La regla IMAP #' . ($index + 1) . ' apunta a un usuario no válido o inactivo.'];
            }
        }
    } catch (Throwable) {
        return ['ok' => false, 'error' => 'Las reglas de responsable IMAP no contienen JSON válido.'];
    }
}
if (!in_array($captchaProvider, ['none', 'turnstile'], true)) {
    return ['ok' => false, 'error' => 'Proveedor captcha no soportado.'];
}
if ($captchaProvider === 'turnstile') {
    if ($captchaSiteKey === '') {
        return ['ok' => false, 'error' => 'La Site Key de Turnstile es obligatoria cuando activas captcha.'];
    }
    if (trim($captchaSecretKey) === '') {
        $stmtCurrentCaptcha = $pdo->prepare('SELECT `value` FROM settings WHERE `key` = :key LIMIT 1');
        $stmtCurrentCaptcha->execute([':key' => 'captcha_secret_key']);
        $existingCaptchaSecret = (string) ($stmtCurrentCaptcha->fetchColumn() ?: '');
        if ($existingCaptchaSecret === '') {
            return ['ok' => false, 'error' => 'La Secret Key de Turnstile es obligatoria cuando activas captcha.'];
        }
    }
}
if ($publicRateLimitRead < 10 || $publicRateLimitRead > 5000) {
    return ['ok' => false, 'error' => 'El límite público de lectura debe estar entre 10 y 5000 req/min.'];
}
if ($publicRateLimitWrite < 5 || $publicRateLimitWrite > 1000) {
    return ['ok' => false, 'error' => 'El límite público de escritura debe estar entre 5 y 1000 req/min.'];
}
if ($contractsSignMaxFailedAttempts < 1 || $contractsSignMaxFailedAttempts > 20) {
    return ['ok' => false, 'error' => 'Máximo intentos fallidos de firma debe estar entre 1 y 20.'];
}
if ($contractsSignRateGetIp < 10 || $contractsSignRateGetIp > 1000) {
    return ['ok' => false, 'error' => 'Rate-limit GET por IP de firma debe estar entre 10 y 1000.'];
}
if ($contractsSignRateGetToken < 5 || $contractsSignRateGetToken > 400) {
    return ['ok' => false, 'error' => 'Rate-limit GET por token de firma debe estar entre 5 y 400.'];
}
if ($contractsSignRatePostToken < 2 || $contractsSignRatePostToken > 100) {
    return ['ok' => false, 'error' => 'Rate-limit POST por token de firma debe estar entre 2 y 100.'];
}
if ($contractsSignRateWindowSeconds < 60 || $contractsSignRateWindowSeconds > 3600) {
    return ['ok' => false, 'error' => 'Ventana de rate-limit de firma debe estar entre 60 y 3600 segundos.'];
}

try {
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'sqlite') {
        $stmtUpsert = $pdo->prepare("
            INSERT INTO settings (key, value)
            VALUES (:key, :value)
            ON CONFLICT(key) DO UPDATE SET value = excluded.value
        ");
    } else {
        $stmtUpsert = $pdo->prepare("
            INSERT INTO settings (`key`, `value`)
            VALUES (:key, :value)
            ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)
        ");
    }

    $stmtCurrent = $pdo->prepare('SELECT `value` FROM settings WHERE `key` = :key LIMIT 1');
    $stmtCurrent->execute([':key' => 'smtp_password']);
    $existingSmtpPassword = (string) ($stmtCurrent->fetchColumn() ?: '');
    $existingSmtpPassword = app_secret_decrypt_string($existingSmtpPassword);
    if ($smtpMode === 'custom') {
        $smtpPasswordToStore = trim($smtpPassword) !== '' ? trim($smtpPassword) : $existingSmtpPassword;
        $smtpPasswordToStore = app_secret_encrypt_string($smtpPasswordToStore);
    } else {
        $smtpPasswordToStore = '';
        $smtpHost = '';
        $smtpPort = 587;
        $smtpEncryption = 'tls';
        $smtpUsername = '';
        $smtpFromName = '';
        $smtpFromEmail = '';
    }
    $stmtCurrent->execute([':key' => 'captcha_secret_key']);
    $existingCaptchaSecret = (string) ($stmtCurrent->fetchColumn() ?: '');
    $existingCaptchaSecret = app_secret_decrypt_string($existingCaptchaSecret);
    $captchaSecretToStore = trim($captchaSecretKey) !== '' ? trim($captchaSecretKey) : $existingCaptchaSecret;
    $captchaSecretToStore = app_secret_encrypt_string($captchaSecretToStore);
    $stmtCurrent->execute([':key' => 'imap_password']);
    $existingImapPassword = (string) ($stmtCurrent->fetchColumn() ?: '');
    $existingImapPassword = app_secret_decrypt_string($existingImapPassword);
    $imapPasswordToStore = trim($imapPassword) !== '' ? trim($imapPassword) : $existingImapPassword;
    $imapPasswordToStore = app_secret_encrypt_string($imapPasswordToStore);

    if ($imapTestOnly) {
        $imapSettings = [
            'enabled' => true,
            'host' => $imapHost,
            'port' => $imapPort,
            'encryption' => $imapEncryption,
            'username' => $imapUsername,
            'password' => $imapPasswordToStore !== '' ? app_secret_decrypt_string($imapPasswordToStore) : '',
            'mailbox' => $imapMailbox !== '' ? $imapMailbox : 'INBOX',
            'validate_cert' => $imapValidateCert === '1',
            'poll_minutes' => max(1, $imapPollMinutes),
            'ticket_department' => $imapTicketDepartment !== '' ? $imapTicketDepartment : 'Soporte',
            'ticket_priority' => $imapTicketPriority !== '' ? $imapTicketPriority : 'normal',
            'default_owner_user_id' => $imapDefaultOwnerUserId,
            'owner_rules' => imap_ticket_ingest_parse_owner_rules($imapOwnerRulesJson),
            'mark_seen' => $imapMarkSeen === '1',
            'max_per_run' => max(1, min(200, $imapMaxPerRun)),
        ];
        $imapTestResult = imap_ticket_ingest_test($imapSettings);
        if (!($imapTestResult['ok'] ?? false)) {
            return ['ok' => false, 'error' => (string) ($imapTestResult['error'] ?? 'No se pudo validar IMAP.'), 'result_type' => 'imap_test'];
        }
        return [
            'ok' => true,
            'error' => null,
            'result_type' => 'imap_test',
            'imap_messages' => (int) ($imapTestResult['messages'] ?? 0),
            'imap_unseen' => (int) ($imapTestResult['unseen'] ?? 0),
            'imap_mailbox' => (string) ($imapTestResult['mailbox'] ?? 'INBOX'),
        ];
    }

    $stmtCurrent->execute([':key' => 'business_logo_path']);
    $existingLogoPath = trim((string) ($stmtCurrent->fetchColumn() ?: ''));
    $logoPathToStore = $existingLogoPath;

    if ($logoDelete && $existingLogoPath !== '') {
        $absLogo = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, ltrim($existingLogoPath, '/\\'));
        if (is_file($absLogo)) {
            @unlink($absLogo);
        }
        $logoPathToStore = '';
    }

    if (isset($_FILES['business_logo']) && is_array($_FILES['business_logo'])) {
        $fileErr = (int) ($_FILES['business_logo']['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($fileErr !== UPLOAD_ERR_NO_FILE) {
            if ($fileErr !== UPLOAD_ERR_OK) {
                return ['ok' => false, 'error' => 'No se pudo subir el logo.'];
            }
            $tmp = (string) ($_FILES['business_logo']['tmp_name'] ?? '');
            $size = (int) ($_FILES['business_logo']['size'] ?? 0);
            $name = (string) ($_FILES['business_logo']['name'] ?? 'logo');
            if ($tmp === '' || !is_uploaded_file($tmp)) {
                return ['ok' => false, 'error' => 'Archivo de logo inválido.'];
            }
            if ($size <= 0 || $size > 5 * 1024 * 1024) {
                return ['ok' => false, 'error' => 'El logo debe pesar como máximo 5 MB.'];
            }
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if (!in_array($ext, ['svg', 'png'], true)) {
                return ['ok' => false, 'error' => 'Formato de logo no permitido. Solo se admiten SVG o PNG.'];
            }
            if ($ext === 'svg') {
                $svgRaw = @file_get_contents($tmp);
                if (!is_string($svgRaw) || stripos($svgRaw, '<svg') === false) {
                    return ['ok' => false, 'error' => 'El archivo no es un SVG válido.'];
                }
                if (stripos($svgRaw, '<script') !== false) {
                    return ['ok' => false, 'error' => 'El SVG contiene scripts no permitidos.'];
                }
            } else {
                $pngInfo = @getimagesize($tmp);
                if (!is_array($pngInfo) || (int) ($pngInfo[2] ?? 0) !== IMAGETYPE_PNG) {
                    return ['ok' => false, 'error' => 'El archivo no es un PNG válido.'];
                }
            }

            $targetDirRel = 'uploads/business';
            $targetDirAbs = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'business';
            if (!is_dir($targetDirAbs) && !mkdir($targetDirAbs, 0775, true) && !is_dir($targetDirAbs)) {
                return ['ok' => false, 'error' => 'No se pudo preparar el directorio del logo.'];
            }

            $targetName = 'logo_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
            $targetAbs = $targetDirAbs . DIRECTORY_SEPARATOR . $targetName;
            if (!move_uploaded_file($tmp, $targetAbs)) {
                return ['ok' => false, 'error' => 'No se pudo guardar el archivo de logo.'];
            }

            if ($existingLogoPath !== '') {
                $oldAbs = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, ltrim($existingLogoPath, '/\\'));
                if (is_file($oldAbs)) {
                    @unlink($oldAbs);
                }
            }

            $logoPathToStore = $targetDirRel . '/' . $targetName;
        }
    }

    $pairs = [
        'business_name' => $businessName,
        'business_legal_name' => $businessLegalName,
        'business_tax_id' => $businessTaxId,
        'business_email' => $businessEmail,
        'business_phone' => $businessPhone,
        'business_website' => $businessWebsite,
        'business_privacy_policy_url' => $businessPrivacyPolicyUrl,
        'business_country' => $businessCountry !== '' ? $businessCountry : 'España',
        'business_postal_code' => $businessPostalCode,
        'business_address' => $businessAddress,
        'business_logo_path' => $logoPathToStore,
        'smtp_mode' => $smtpMode,
        'smtp_host' => $smtpHost,
        'smtp_enabled' => $smtpMode === 'disabled' ? '0' : '1',
        'smtp_port' => (string) $smtpPort,
        'smtp_encryption' => $smtpEncryption,
        'smtp_username' => $smtpUsername,
        'smtp_password' => $smtpPasswordToStore,
        'smtp_from_name' => $smtpFromName,
        'smtp_from_email' => $smtpFromEmail,
        'imap_enabled' => $imapEnabled,
        'imap_host' => $imapHost,
        'imap_port' => (string) $imapPort,
        'imap_encryption' => $imapEncryption,
        'imap_username' => $imapUsername,
        'imap_password' => $imapPasswordToStore,
        'imap_mailbox' => $imapMailbox !== '' ? $imapMailbox : 'INBOX',
        'imap_validate_cert' => $imapValidateCert,
        'imap_poll_minutes' => (string) $imapPollMinutes,
        'imap_ticket_department' => $imapTicketDepartment !== '' ? $imapTicketDepartment : 'Soporte',
        'imap_ticket_priority' => $imapTicketPriority !== '' ? $imapTicketPriority : 'normal',
        'imap_default_owner_user_id' => (string) $imapDefaultOwnerUserId,
        'imap_owner_rules_json' => $imapOwnerRulesJson,
        'imap_mark_seen' => $imapMarkSeen,
        'imap_max_per_run' => (string) $imapMaxPerRun,
        'captcha_provider' => $captchaProvider,
        'captcha_site_key' => $captchaSiteKey,
        'captcha_secret_key' => $captchaSecretToStore,
        'captcha_enforced_staff' => $captchaEnforcedStaff,
        'captcha_enforced_portal' => $captchaEnforcedPortal,
        'google_client_signup_enabled' => $googleClientSignupEnabled,
        'public_rate_limit_read_per_min' => (string) $publicRateLimitRead,
        'public_rate_limit_write_per_min' => (string) $publicRateLimitWrite,
        'contracts_sign_max_failed_attempts' => (string) $contractsSignMaxFailedAttempts,
        'contracts_sign_rate_get_ip' => (string) $contractsSignRateGetIp,
        'contracts_sign_rate_get_token' => (string) $contractsSignRateGetToken,
        'contracts_sign_rate_post_token' => (string) $contractsSignRatePostToken,
        'contracts_sign_rate_window_seconds' => (string) $contractsSignRateWindowSeconds,
    ];

    foreach ($pairs as $k => $v) {
        $stmtUpsert->execute([':key' => $k, ':value' => (string) $v]);
    }

    return ['ok' => true, 'error' => null, 'result_type' => 'general_saved'];
} catch (Throwable $e) {
    error_log('Error al guardar configuración general: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la configuración general.'];
}

