<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://www.forgenex.com | info@forgenex.com)
 */

/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../src/Mail/campaign_mailer.php';

$mode = strtolower(trim((string) ($_POST['campaign_delivery_mode'] ?? 'custom_brevo')));
if (!in_array($mode, ['custom_brevo', 'disabled'], true)) {
    return ['ok' => false, 'error' => 'Las campañas solo admiten Brevo como proveedor de envío.'];
}

$settings = campaign_mailer_load_settings($pdo);

$enabled = ((int) ($_POST['campaign_brevo_enabled'] ?? 0)) === 1 ? '1' : '0';
$apiKeyRaw = trim((string) ($_POST['campaign_brevo_api_key'] ?? ''));
$senderName = trim((string) ($_POST['campaign_brevo_sender_name'] ?? ''));
$senderEmail = trim((string) ($_POST['campaign_brevo_sender_email'] ?? ''));
if ($senderEmail !== '' && !filter_var($senderEmail, FILTER_VALIDATE_EMAIL)) {
    return ['ok' => false, 'error' => 'El remitente email de Brevo no es válido.'];
}

try {
    $existing = is_array($settings['custom_brevo'] ?? null) ? $settings['custom_brevo'] : [];
    $apiKey = $apiKeyRaw !== '' ? $apiKeyRaw : (string) ($existing['api_key'] ?? '');
    $senderName = $senderName !== '' ? $senderName : (string) ($existing['sender_name'] ?? '');
    $senderEmail = $senderEmail !== '' ? $senderEmail : (string) ($existing['sender_email'] ?? '');

    if ($mode === 'custom_brevo') {
        $enabled = '1';
        if ($apiKey === '' || $senderName === '' || $senderEmail === '') {
            return ['ok' => false, 'error' => 'Completa API key y remitente para usar Brevo propio en campañas.'];
        }
    }

    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $sql = $driver === 'sqlite'
        ? 'INSERT INTO settings (key, value) VALUES (:key, :value) ON CONFLICT(key) DO UPDATE SET value = excluded.value'
        : 'INSERT INTO settings (`key`, `value`) VALUES (:key, :value) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)';
    $upsert = $pdo->prepare($sql);
    foreach ([
        'campaign_delivery_mode' => $mode,
        'campaign_delivery_default' => 'brevo',
        'campaign_brevo_enabled' => $enabled,
        'campaign_brevo_api_key' => app_secret_encrypt_string($apiKey),
        'campaign_brevo_sender_name' => $senderName,
        'campaign_brevo_sender_email' => $senderEmail,
    ] as $key => $value) {
        $upsert->execute([':key' => $key, ':value' => $value]);
    }

    return ['ok' => true, 'error' => null, 'result_type' => 'delivery_provider_saved'];
} catch (Throwable $e) {
    error_log('Error al guardar Brevo de campañas: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la configuración de Brevo para campañas.'];
}
