<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */


function campaign_mailer_settings_upsert(PDO $pdo, string $key, string $value): void
{
    $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    if ($driver === 'sqlite') {
        $stmt = $pdo->prepare("
            INSERT INTO settings (key, value)
            VALUES (:key, :value)
            ON CONFLICT(key) DO UPDATE SET value = excluded.value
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
}

function campaign_mailer_absolute_url(string $path): string
{
    return app_absolute_url($path);
}

function campaign_mailer_ensure_brevo_webhook_secret(PDO $pdo): string
{
    static $cache = null;
    if (is_string($cache) && $cache !== '') {
        return $cache;
    }

    $envSecret = trim((string) app_env('CAMPAIGN_BREVO_WEBHOOK_SECRET', ''));
    if ($envSecret !== '') {
        $cache = $envSecret;
        return $cache;
    }

    try {
        $stmt = $pdo->prepare("SELECT `value` FROM settings WHERE `key` = :key LIMIT 1");
        $stmt->execute([':key' => 'campaign_brevo_webhook_secret']);
        $secret = trim((string) ($stmt->fetchColumn() ?: ''));
        if ($secret === '') {
            $secret = bin2hex(random_bytes(24));
            campaign_mailer_settings_upsert($pdo, 'campaign_brevo_webhook_secret', $secret);
        }
        $cache = $secret;
        return $cache;
    } catch (Throwable $e) {
        $cache = '';
        return '';
    }
}

function campaign_mailer_has_brevo_settings(array $config): bool
{
    return trim((string) ($config['api_key'] ?? '')) !== ''
        && trim((string) ($config['sender_email'] ?? '')) !== ''
        && filter_var((string) ($config['sender_email'] ?? ''), FILTER_VALIDATE_EMAIL);
}

function campaign_mailer_send_brevo_payload(
    array $brevo,
    string $toEmail,
    string $subject,
    string $textBody,
    ?string $htmlBody = null,
    ?string $toName = null,
    ?array $attachments = null,
    ?array $customHeaders = null
): array {
    $apiKey = trim((string) ($brevo['api_key'] ?? ''));
    $senderName = trim((string) ($brevo['sender_name'] ?? ''));
    $senderEmail = trim((string) ($brevo['sender_email'] ?? ''));

    if ($apiKey === '' || $senderEmail === '' || !filter_var($senderEmail, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Brevo no está configurado completamente.', 'provider' => 'brevo'];
    }
    if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Email destino inválido.', 'provider' => 'brevo'];
    }

    $payload = [
        'sender' => [
            'name' => $senderName !== '' ? $senderName : 'NEXGestión',
            'email' => $senderEmail,
        ],
        'to' => [[
            'email' => $toEmail,
            'name' => trim((string) $toName) !== '' ? trim((string) $toName) : null,
        ]],
        'subject' => $subject,
        'textContent' => $textBody,
        'htmlContent' => trim((string) $htmlBody) !== '' ? (string) $htmlBody : nl2br(htmlspecialchars($textBody, ENT_QUOTES, 'UTF-8')),
    ];
    if ($payload['to'][0]['name'] === null) {
        unset($payload['to'][0]['name']);
    }

    $normalizedAttachments = [];
    if (is_array($attachments)) {
        foreach ($attachments as $attachment) {
            if (!is_array($attachment)) {
                continue;
            }
            $path = trim((string) ($attachment['path'] ?? ''));
            $name = trim((string) ($attachment['name'] ?? ''));
            if ($path === '' || !is_file($path) || !is_readable($path)) {
                continue;
            }
            if ($name === '') {
                $name = basename($path);
            }
            $binary = file_get_contents($path);
            if (!is_string($binary)) {
                continue;
            }
            $normalizedAttachments[] = [
                'name' => $name,
                'content' => base64_encode($binary),
            ];
        }
    }
    if ($normalizedAttachments !== []) {
        $payload['attachment'] = $normalizedAttachments;
    }
    if (is_array($customHeaders) && $customHeaders !== []) {
        $payload['headers'] = $customHeaders;
    }

    $jsonPayload = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($jsonPayload) || $jsonPayload === '') {
        return ['ok' => false, 'error' => 'No se pudo serializar payload de Brevo.', 'provider' => 'brevo'];
    }

    $context = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => implode("\r\n", [
                'accept: application/json',
                'content-type: application/json',
                'api-key: ' . $apiKey,
            ]),
            'content' => $jsonPayload,
            'timeout' => 20,
            'ignore_errors' => true,
        ],
    ]);

    $response = @file_get_contents('https://api.brevo.com/v3/smtp/email', false, $context);
    $statusLine = '';
    if (isset($http_response_header) && is_array($http_response_header) && isset($http_response_header[0])) {
        $statusLine = (string) $http_response_header[0];
    }
    $statusCode = 0;
    if (preg_match('/\s(\d{3})\s/', $statusLine, $m) === 1) {
        $statusCode = (int) $m[1];
    }

    $decodedResponse = null;
    if (is_string($response) && trim($response) !== '') {
        $decoded = json_decode($response, true);
        if (is_array($decoded)) {
            $decodedResponse = $decoded;
        }
    }
    $providerMessageId = '';
    if (is_array($decodedResponse)) {
        $providerMessageId = trim((string) ($decodedResponse['messageId'] ?? ''));
        if ($providerMessageId === '' && isset($decodedResponse['messageIds'][0])) {
            $providerMessageId = trim((string) $decodedResponse['messageIds'][0]);
        }
    }

    if ($statusCode < 200 || $statusCode >= 300) {
        $detail = '';
        if (is_string($response) && trim($response) !== '') {
            $detail = trim($response);
        }
        return [
            'ok' => false,
            'error' => 'Brevo rechazó el envío' . ($detail !== '' ? (': ' . $detail) : '.'),
            'provider' => 'brevo',
            'provider_message_id' => $providerMessageId,
            'provider_trace_summary' => 'Brevo devolvió HTTP ' . ($statusCode > 0 ? $statusCode : 0) . '.',
            'provider_response_data' => [
                'status_code' => $statusCode,
                'status_line' => $statusLine,
                'body' => $decodedResponse ?? $response,
            ],
        ];
    }

    return [
        'ok' => true,
        'error' => null,
        'provider' => 'brevo',
        'provider_message_id' => $providerMessageId,
        'provider_trace_summary' => $providerMessageId !== '' ? 'Brevo aceptó el envío y devolvió messageId.' : 'Brevo aceptó el envío.',
        'provider_response_data' => [
            'status_code' => $statusCode,
            'status_line' => $statusLine,
            'body' => $decodedResponse ?? $response,
        ],
    ];
}

function campaign_mailer_load_settings(PDO $pdo): array
{
    $keys = [
        'campaign_delivery_mode',
        'campaign_delivery_default',
        'campaign_brevo_enabled',
        'campaign_brevo_api_key',
        'campaign_brevo_sender_name',
        'campaign_brevo_sender_email',
        'brevo_enabled',
        'brevo_api_key',
        'brevo_sender_name',
        'brevo_sender_email',
        'campaign_brevo_webhook_secret',
    ];

    $map = [];
    $stmt = $pdo->query('SELECT `key`, `value` FROM settings');
    $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    foreach ($rows as $row) {
        $key = trim((string) ($row['key'] ?? ''));
        if ($key === '' || !in_array($key, $keys, true)) {
            continue;
        }
        $map[$key] = (string) ($row['value'] ?? '');
    }

    $customBrevoApiKey = app_secret_decrypt_string((string) ($map['campaign_brevo_api_key'] ?? ''));
    if ($customBrevoApiKey === '') {
        $customBrevoApiKey = app_secret_decrypt_string((string) ($map['brevo_api_key'] ?? ''));
    }
    $customBrevo = [
        'enabled' => ((string) ($map['campaign_brevo_enabled'] ?? ($map['brevo_enabled'] ?? '0'))) === '1',
        'api_key' => $customBrevoApiKey,
        'sender_name' => trim((string) ($map['campaign_brevo_sender_name'] ?? ($map['brevo_sender_name'] ?? ''))),
        'sender_email' => trim((string) ($map['campaign_brevo_sender_email'] ?? ($map['brevo_sender_email'] ?? ''))),
    ];
    $customBrevo['available'] = ((bool) $customBrevo['enabled']) && campaign_mailer_has_brevo_settings($customBrevo);
    $customBrevo['api_key_masked'] = trim((string) ($customBrevo['api_key'] ?? '')) !== '';
    $validModes = ['custom_brevo', 'disabled'];
    $mode = strtolower(trim((string) ($map['campaign_delivery_mode'] ?? '')));
    if (!in_array($mode, $validModes, true)) {
        if ($customBrevo['available']) {
            $mode = 'custom_brevo';
        } else {
            $mode = 'disabled';
        }
    }

    $resolvedProvider = 'disabled';
    if ($mode === 'custom_brevo' && $customBrevo['available']) {
        $resolvedProvider = 'brevo';
    }

    return [
        'mode' => $mode,
        'resolved_provider' => $resolvedProvider,
        'brevo' => [
            'available' => $customBrevo['available'],
            'source' => $customBrevo['available'] ? 'customer' : '',
            'sender_name' => trim((string) ($customBrevo['sender_name'] ?? '')),
            'sender_email' => trim((string) ($customBrevo['sender_email'] ?? '')),
            'api_key_masked' => (bool) ($customBrevo['api_key_masked'] ?? false),
        ],
        'custom_brevo' => $customBrevo,
        'webhooks' => [
            'brevo' => [
                'url' => campaign_mailer_absolute_url('campaign_webhook.php?provider=brevo'),
                'header_name' => 'X-Crm-Webhook-Secret',
                'header_value' => campaign_mailer_ensure_brevo_webhook_secret($pdo),
            ],
        ],
    ];
}

function campaign_mailer_resolve_provider(array $settings, string $requestedProvider): array
{
    $requestedProvider = strtolower(trim($requestedProvider));
    if ($requestedProvider === '' || $requestedProvider === 'default') {
        $requestedProvider = 'default';
    }

    $mode = strtolower(trim((string) ($settings['mode'] ?? 'disabled')));
    $customBrevo = is_array($settings['custom_brevo'] ?? null) ? $settings['custom_brevo'] : [];
    if (!in_array($requestedProvider, ['default', 'brevo'], true)) {
        return ['ok' => false, 'error' => 'Las campañas solo se envían mediante Brevo.'];
    }
    if ($mode === 'custom_brevo' && (bool) ($customBrevo['available'] ?? false)) {
        return ['ok' => true, 'provider' => 'brevo', 'config' => $customBrevo];
    }
    return ['ok' => false, 'error' => 'Configura tu proveedor de campañas antes de enviar.'];
}

function campaign_mailer_send(
    PDO $pdo,
    string $toEmail,
    string $subject,
    string $textBody,
    ?string $htmlBody = null,
    ?string $toName = null,
    ?array $options = null
): array {
    $options = is_array($options) ? $options : [];
    $attachments = is_array($options['attachments'] ?? null) ? $options['attachments'] : [];
    $headers = is_array($options['headers'] ?? null) ? $options['headers'] : [];
    $provider = strtolower(trim((string) ($options['provider'] ?? 'default')));
    if (!in_array($provider, ['default', 'brevo'], true)) {
        $provider = 'default';
    }

    $settings = campaign_mailer_load_settings($pdo);
    $resolved = campaign_mailer_resolve_provider($settings, $provider);
    if (!($resolved['ok'] ?? false)) {
        return [
            'ok' => false,
            'error' => (string) ($resolved['error'] ?? 'No se pudo resolver el proveedor de campañas.'),
            'provider' => 'unknown',
        ];
    }

    $config = is_array($resolved['config'] ?? null) ? $resolved['config'] : [];
    return campaign_mailer_send_brevo_payload($config, $toEmail, $subject, $textBody, $htmlBody, $toName, $attachments, $headers);
}
