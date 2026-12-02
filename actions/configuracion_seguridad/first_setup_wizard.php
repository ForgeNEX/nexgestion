<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

/** @var PDO $pdo */
/** @var array $current_user */

$groupName = strtolower(trim((string) ($current_user['group_name'] ?? '')));
$isAdminGroup = in_array($groupName, ['administrador', 'admin', 'administrator'], true);
if (!$isAdminGroup) {
    return ['ok' => false, 'error' => 'Solo administradores pueden usar el asistente de configuración inicial.'];
}

$userId = (int) ($current_user['id'] ?? 0);
if ($userId <= 0) {
    return ['ok' => false, 'error' => 'No se pudo identificar el usuario actual.'];
}

$decision = strtolower(trim((string) ($_POST['decision'] ?? '')));
if (!in_array($decision, ['finish', 'dismiss'], true)) {
    return ['ok' => false, 'error' => 'Decisión inválida para el asistente.'];
}

$upsertUserSetting = static function (PDO $pdo, int $uid, string $key, string $value): void {
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'sqlite') {
        $stmt = $pdo->prepare("
            INSERT INTO user_settings (user_id, setting_key, setting_value)
            VALUES (:user_id, :setting_key, :setting_value)
            ON CONFLICT(user_id, setting_key) DO UPDATE SET setting_value = excluded.setting_value
        ");
    } else {
        $stmt = $pdo->prepare("
            INSERT INTO user_settings (user_id, setting_key, setting_value)
            VALUES (:user_id, :setting_key, :setting_value)
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
        ");
    }
    $stmt->execute([
        ':user_id' => $uid,
        ':setting_key' => $key,
        ':setting_value' => $value,
    ]);
};

$upsertGlobalSetting = static function (PDO $pdo, string $key, string $value): void {
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'sqlite') {
        $stmt = $pdo->prepare("
            INSERT INTO settings (`key`, `value`)
            VALUES (:key, :value)
            ON CONFLICT(`key`) DO UPDATE SET `value` = excluded.`value`
        ");
    } else {
        $stmt = $pdo->prepare("
            INSERT INTO settings (`key`, `value`)
            VALUES (:key, :value)
            ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)
        ");
    }
    $stmt->execute([
        ':key' => $key,
        ':value' => $value,
    ]);
};

try {
    if ($decision === 'dismiss') {
        $state = [
            'status' => 'dismissed',
            'updated_at' => date('c'),
            'message' => 'Asistente descartado globalmente.',
        ];
        $upsertUserSetting($pdo, $userId, 'first_setup_wizard_state_v1', json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $upsertGlobalSetting($pdo, 'first_setup_wizard_disabled_global', '1');
        return ['ok' => true, 'message' => 'Asistente descartado para todos los administradores. Puedes configurar todo manualmente desde admin.php (Ajustes).'];
    }

    $originalPost = $_POST;
    $settingsPayload = [
        'business_name' => (string) ($_POST['business_name'] ?? ''),
        'business_legal_name' => (string) ($_POST['business_legal_name'] ?? ''),
        'business_tax_id' => (string) ($_POST['business_tax_id'] ?? ''),
        'business_email' => (string) ($_POST['business_email'] ?? ''),
        'business_phone' => (string) ($_POST['business_phone'] ?? ''),
        'business_website' => (string) ($_POST['business_website'] ?? ''),
        'business_privacy_policy_url' => (string) ($_POST['business_privacy_policy_url'] ?? ''),
        'business_country' => (string) ($_POST['business_country'] ?? 'España'),
        'business_address' => (string) ($_POST['business_address'] ?? ''),
        'smtp_enabled' => ((string) ($_POST['smtp_enabled'] ?? '0')) === '1' ? '1' : '0',
        'smtp_host' => (string) ($_POST['smtp_host'] ?? ''),
        'smtp_port' => (string) ($_POST['smtp_port'] ?? '587'),
        'smtp_encryption' => (string) ($_POST['smtp_encryption'] ?? 'tls'),
        'smtp_username' => (string) ($_POST['smtp_username'] ?? ''),
        'smtp_password' => (string) ($_POST['smtp_password'] ?? ''),
        'smtp_from_name' => (string) ($_POST['smtp_from_name'] ?? ''),
        'smtp_from_email' => (string) ($_POST['smtp_from_email'] ?? ''),
        'captcha_provider' => (string) ($_POST['captcha_provider'] ?? 'none'),
        'captcha_site_key' => (string) ($_POST['captcha_site_key'] ?? ''),
        'captcha_secret_key' => (string) ($_POST['captcha_secret_key'] ?? ''),
        'captcha_enforced_staff' => ((string) ($_POST['captcha_enforced_staff'] ?? '0')) === '1' ? '1' : '0',
        'captcha_enforced_portal' => ((string) ($_POST['captcha_enforced_portal'] ?? '0')) === '1' ? '1' : '0',
        'public_rate_limit_read_per_min' => (string) ($_POST['public_rate_limit_read_per_min'] ?? '180'),
        'public_rate_limit_write_per_min' => (string) ($_POST['public_rate_limit_write_per_min'] ?? '30'),
        'business_logo_delete' => '0',
    ];
    $_POST = $settingsPayload;
    $saveResult = require __DIR__ . '/../configuracion/save_general.php';
    $_POST = $originalPost;

    if (!is_array($saveResult) || !($saveResult['ok'] ?? false)) {
        $error = is_array($saveResult) ? (string) ($saveResult['error'] ?? 'No se pudo guardar la configuración general.') : 'No se pudo guardar la configuración general.';
        return ['ok' => false, 'error' => $error];
    }

    $state = [
        'status' => 'completed',
        'updated_at' => date('c'),
        'message' => 'Configuración inicial completada.',
    ];
    $upsertUserSetting($pdo, $userId, 'first_setup_wizard_state_v1', json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    $upsertGlobalSetting($pdo, 'first_setup_wizard_disabled_global', '1');
    return ['ok' => true, 'message' => 'Asistente completado y configuración inicial guardada.'];
} catch (Throwable $e) {
    error_log('Error en first_setup_wizard: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo completar el asistente de configuración inicial.'];
}
