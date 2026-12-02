<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// src/Mail/smtp_mailer.php - envío SMTP básico reutilizable

function smtp_mailer_log_delivery_event(string $level, string $message, array $context = []): void
{
    if (function_exists('app_log')) {
        try {
            app_log()->log($level, $message, $context);
            return;
        } catch (Throwable) {
        }
    }

    $suffix = $context !== [] ? ' | ' . json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '';
    error_log('[smtp-mailer][' . strtoupper($level) . '] ' . $message . $suffix);
}

function smtp_mailer_read_response($stream): array
{
    $buffer = '';
    while (!feof($stream)) {
        $line = fgets($stream, 1024);
        if ($line === false) {
            break;
        }
        $buffer .= $line;
        if (strlen($line) >= 4 && $line[3] === ' ') {
            break;
        }
    }

    $code = 0;
    if (preg_match('/^(\d{3})/m', $buffer, $match) === 1) {
        $code = (int) $match[1];
    }
    return [$code, trim($buffer)];
}

function smtp_mailer_command($stream, string $command, array $allowedCodes): array
{
    fwrite($stream, $command . "\r\n");
    [$code, $response] = smtp_mailer_read_response($stream);
    if (!in_array($code, $allowedCodes, true)) {
        return [false, $response !== '' ? $response : 'Respuesta SMTP inválida.'];
    }
    return [true, $response];
}

function smtp_mailer_encode_header(string $value): string
{
    $value = trim($value);
    if ($value === '') {
        return '';
    }
    if (!preg_match('/[^\x20-\x7E]/', $value)) {
        return $value;
    }
    if (function_exists('mb_encode_mimeheader')) {
        return mb_encode_mimeheader($value, 'UTF-8', 'B', "\r\n");
    }
    return '=?UTF-8?B?' . base64_encode($value) . '?=';
}

function smtp_mailer_timeout_seconds(string $environmentKey, int $default): int
{
    $raw = function_exists('app_env')
        ? app_env($environmentKey, (string) $default)
        : getenv($environmentKey);
    $value = (int) $raw;
    if ($value <= 0) {
        $value = $default;
    }

    return min(15, max(1, $value));
}

function smtp_mailer_env_defaults(): array
{
    return [
        'enabled' => trim((string) app_env('SMTP_DEFAULT_ENABLED', '')),
        'host' => trim((string) app_env('SMTP_DEFAULT_HOST', '')),
        'port' => trim((string) app_env('SMTP_DEFAULT_PORT', '')),
        'encryption' => trim((string) app_env('SMTP_DEFAULT_ENCRYPTION', '')),
        'username' => trim((string) app_env('SMTP_DEFAULT_USERNAME', '')),
        'password' => trim((string) app_env('SMTP_DEFAULT_PASSWORD', '')),
        'from_name' => trim((string) app_env('SMTP_DEFAULT_FROM_NAME', '')),
        'from_email' => trim((string) app_env('SMTP_DEFAULT_FROM_EMAIL', '')),
    ];
}

function smtp_mailer_has_platform_defaults(array $envDefaults): bool
{
    return (($envDefaults['enabled'] ?? '') === '1')
        && trim((string) ($envDefaults['host'] ?? '')) !== ''
        && trim((string) ($envDefaults['from_name'] ?? '')) !== ''
        && trim((string) ($envDefaults['from_email'] ?? '')) !== '';
}

function smtp_mailer_resolve_mode(array $map, array $envDefaults): string
{
    $storedMode = strtolower(trim((string) ($map['smtp_mode'] ?? '')));
    if (in_array($storedMode, ['platform', 'custom', 'disabled'], true)) {
        return $storedMode;
    }

    $envAvailable = smtp_mailer_has_platform_defaults($envDefaults);
    $dbPassword = app_secret_decrypt_string((string) ($map['smtp_password'] ?? ''));
    $customFields = [
        'host' => trim((string) ($map['smtp_host'] ?? '')),
        'port' => trim((string) ($map['smtp_port'] ?? '')),
        'encryption' => trim((string) ($map['smtp_encryption'] ?? '')),
        'username' => trim((string) ($map['smtp_username'] ?? '')),
        'password' => trim((string) $dbPassword),
        'from_name' => trim((string) ($map['smtp_from_name'] ?? '')),
        'from_email' => trim((string) ($map['smtp_from_email'] ?? '')),
    ];
    $meaningfulCustomFields = [
        $customFields['host'],
        $customFields['username'],
        $customFields['password'],
        $customFields['from_name'],
        $customFields['from_email'],
    ];
    $hasCustomData = false;
    foreach ($meaningfulCustomFields as $value) {
        if ($value !== '') {
            $hasCustomData = true;
            break;
        }
    }

    $looksLikePlatform = $envAvailable;
    if ($envAvailable) {
        $comparisons = [
            'host' => trim((string) ($envDefaults['host'] ?? '')),
            'port' => trim((string) ($envDefaults['port'] ?? '')),
            'encryption' => trim((string) ($envDefaults['encryption'] ?? '')),
            'username' => trim((string) ($envDefaults['username'] ?? '')),
            'password' => trim((string) ($envDefaults['password'] ?? '')),
            'from_name' => trim((string) ($envDefaults['from_name'] ?? '')),
            'from_email' => trim((string) ($envDefaults['from_email'] ?? '')),
        ];
        foreach ($comparisons as $key => $expected) {
            $actual = trim((string) ($customFields[$key] ?? ''));
            if ($actual !== '' && $actual !== $expected) {
                $looksLikePlatform = false;
                break;
            }
        }
    }

    $enabledFlag = ((string) ($map['smtp_enabled'] ?? '0')) === '1';
    if ($enabledFlag === false) {
        return $envAvailable && !$hasCustomData ? 'platform' : 'disabled';
    }
    if ($looksLikePlatform) {
        return 'platform';
    }
    if ($hasCustomData) {
        return 'custom';
    }
    return $envAvailable ? 'platform' : 'disabled';
}

function smtp_mailer_load_settings(PDO $pdo): array
{
    $keys = [
        'smtp_mode',
        'smtp_enabled',
        'smtp_host',
        'smtp_port',
        'smtp_encryption',
        'smtp_username',
        'smtp_password',
        'smtp_from_name',
        'smtp_from_email',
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

    $envDefaults = smtp_mailer_env_defaults();
    $mode = smtp_mailer_resolve_mode($map, $envDefaults);

    $customPassword = app_secret_decrypt_string((string) ($map['smtp_password'] ?? ''));
    $resolved = [
        'enabled' => false,
        'host' => '',
        'port' => 587,
        'encryption' => 'tls',
        'username' => '',
        'password' => '',
        'from_name' => '',
        'from_email' => '',
    ];

    if ($mode === 'platform') {
        $resolved = [
            'enabled' => ((string) ($envDefaults['enabled'] ?? '0')) === '1',
            'host' => trim((string) ($envDefaults['host'] ?? '')),
            'port' => (int) (($envDefaults['port'] ?? '') !== '' ? $envDefaults['port'] : 587),
            'encryption' => strtolower(trim((string) ($envDefaults['encryption'] ?? 'tls'))),
            'username' => trim((string) ($envDefaults['username'] ?? '')),
            'password' => trim((string) ($envDefaults['password'] ?? '')),
            'from_name' => trim((string) ($envDefaults['from_name'] ?? '')),
            'from_email' => trim((string) ($envDefaults['from_email'] ?? '')),
        ];
    } elseif ($mode === 'custom') {
        $resolved = [
            'enabled' => ((string) ($map['smtp_enabled'] ?? '1')) === '1',
            'host' => trim((string) ($map['smtp_host'] ?? '')),
            'port' => (int) ($map['smtp_port'] ?? 587),
            'encryption' => strtolower(trim((string) ($map['smtp_encryption'] ?? 'tls'))),
            'username' => trim((string) ($map['smtp_username'] ?? '')),
            'password' => $customPassword,
            'from_name' => trim((string) ($map['smtp_from_name'] ?? '')),
            'from_email' => trim((string) ($map['smtp_from_email'] ?? '')),
        ];
    }

    return [
        'mode' => $mode,
        'enabled' => (bool) ($resolved['enabled'] ?? false),
        'host' => trim((string) ($resolved['host'] ?? '')),
        'port' => (int) ($resolved['port'] ?? 587),
        'encryption' => strtolower(trim((string) ($resolved['encryption'] ?? 'tls'))),
        'username' => trim((string) ($resolved['username'] ?? '')),
        'password' => (string) ($resolved['password'] ?? ''),
        'from_name' => trim((string) ($resolved['from_name'] ?? '')),
        'from_email' => trim((string) ($resolved['from_email'] ?? '')),
        'platform_available' => smtp_mailer_has_platform_defaults($envDefaults),
    ];
}

function smtp_mailer_is_available(PDO $pdo, ?array $overrideSmtp = null): bool
{
    $settings = smtp_mailer_load_settings($pdo);
    $settings = smtp_mailer_apply_override($settings, $overrideSmtp);
    if ((bool) ($settings['enabled'] ?? false) !== true) {
        return false;
    }
    $host = (string) ($settings['host'] ?? '');
    $fromName = (string) ($settings['from_name'] ?? '');
    $fromEmail = (string) ($settings['from_email'] ?? '');
    $port = (int) ($settings['port'] ?? 0);
    $encryption = (string) ($settings['encryption'] ?? '');
    if ($host === '' || $fromName === '' || $fromEmail === '') {
        return false;
    }
    if (!filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    if ($port < 1 || $port > 65535) {
        return false;
    }
    if (!in_array($encryption, ['none', 'ssl', 'tls'], true)) {
        return false;
    }
    return true;
}

function smtp_mailer_apply_override(array $settings, ?array $override): array
{
    if (!is_array($override)) {
        return $settings;
    }

    $map = [
        'host' => 'host',
        'port' => 'port',
        'encryption' => 'encryption',
        'username' => 'username',
        'password' => 'password',
        'from_name' => 'from_name',
        'from_email' => 'from_email',
    ];
    foreach ($map as $src => $dest) {
        if (!array_key_exists($src, $override)) {
            continue;
        }
        $value = $override[$src];
        if ($src === 'port') {
            $settings[$dest] = (int) $value;
            continue;
        }
        $settings[$dest] = trim((string) $value);
    }

    return $settings;
}

function smtp_mailer_send(
    PDO $pdo,
    string $toEmail,
    string $subject,
    string $textBody,
    ?string $htmlBody = null,
    ?string $toName = null,
    ?array $options = null
): array {
    $logContext = [
        'to_email' => strtolower(trim($toEmail)),
        'subject' => trim($subject),
    ];
    $settings = smtp_mailer_load_settings($pdo);
    $settings = smtp_mailer_apply_override($settings, is_array($options['smtp'] ?? null) ? $options['smtp'] : null);
    $enabled = (bool) ($settings['enabled'] ?? false);
    $host = (string) ($settings['host'] ?? '');
    $port = (int) ($settings['port'] ?? 587);
    $encryption = (string) ($settings['encryption'] ?? 'tls');
    $username = (string) ($settings['username'] ?? '');
    $password = (string) ($settings['password'] ?? '');
    $fromName = (string) ($settings['from_name'] ?? '');
    $fromEmail = (string) ($settings['from_email'] ?? '');

    if (!$enabled) {
        $result = ['ok' => false, 'error' => 'SMTP desactivado.', 'provider' => 'smtp'];
        smtp_mailer_log_delivery_event('warning', 'Envío SMTP abortado: canal desactivado.', $logContext + ['result' => $result]);
        return $result;
    }
    if ($host === '' || $fromName === '' || $fromEmail === '') {
        $result = ['ok' => false, 'error' => 'SMTP no está configurado completamente.', 'provider' => 'smtp'];
        smtp_mailer_log_delivery_event('warning', 'Envío SMTP abortado: configuración incompleta.', $logContext + ['host' => $host, 'from_email' => $fromEmail, 'result' => $result]);
        return $result;
    }
    if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL) || !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
        $result = ['ok' => false, 'error' => 'Email remitente o destinatario inválido.', 'provider' => 'smtp'];
        smtp_mailer_log_delivery_event('warning', 'Envío SMTP abortado: email inválido.', $logContext + ['from_email' => $fromEmail, 'result' => $result]);
        return $result;
    }
    if ($port < 1 || $port > 65535) {
        $result = ['ok' => false, 'error' => 'Puerto SMTP inválido.', 'provider' => 'smtp'];
        smtp_mailer_log_delivery_event('warning', 'Envío SMTP abortado: puerto inválido.', $logContext + ['port' => $port, 'result' => $result]);
        return $result;
    }
    if (!in_array($encryption, ['none', 'ssl', 'tls'], true)) {
        $result = ['ok' => false, 'error' => 'Cifrado SMTP inválido.', 'provider' => 'smtp'];
        smtp_mailer_log_delivery_event('warning', 'Envío SMTP abortado: cifrado inválido.', $logContext + ['encryption' => $encryption, 'result' => $result]);
        return $result;
    }

    $messageId = trim((string) ($options['message_id'] ?? ''));
    if ($messageId === '') {
        $messageId = '<crm-mail-' . bin2hex(random_bytes(12)) . '@nexgestion.local>';
    }
    $customHeaders = is_array($options['headers'] ?? null) ? $options['headers'] : [];

    $connectTimeout = smtp_mailer_timeout_seconds('CRM_SMTP_CONNECT_TIMEOUT_SECONDS', 5);
    $commandTimeout = smtp_mailer_timeout_seconds('CRM_SMTP_COMMAND_TIMEOUT_SECONDS', 5);
    $remote = ($encryption === 'ssl' ? 'ssl://' : '') . $host . ':' . $port;
    $errno = 0;
    $errstr = '';
    $stream = @stream_socket_client($remote, $errno, $errstr, $connectTimeout);
    if (!is_resource($stream)) {
        $result = [
            'ok' => false,
            'error' => 'No se pudo conectar al servidor SMTP.',
            'provider' => 'smtp',
            'provider_trace_summary' => 'Fallo de conexión SMTP hacia ' . $host . ':' . $port . '.',
            'provider_response_data' => [
                'host' => $host,
                'port' => $port,
                'encryption' => $encryption,
                'errno' => $errno,
                'error' => $errstr,
            ],
        ];
        smtp_mailer_log_delivery_event('error', 'Conexión SMTP fallida.', $logContext + ['host' => $host, 'port' => $port, 'encryption' => $encryption, 'result' => $result]);
        return $result;
    }
    stream_set_timeout($stream, $commandTimeout);

    try {
        [$greetCode, $greetResponse] = smtp_mailer_read_response($stream);
        if ($greetCode !== 220) {
            fclose($stream);
            $result = ['ok' => false, 'error' => 'Servidor SMTP no respondió correctamente: ' . $greetResponse, 'provider' => 'smtp'];
            smtp_mailer_log_delivery_event('error', 'Greeting SMTP inválido.', $logContext + ['host' => $host, 'port' => $port, 'result' => $result]);
            return $result;
        }

        [$okEhlo, $ehloResponse] = smtp_mailer_command($stream, 'EHLO nexgestion.local', [250]);
        if (!$okEhlo) {
            fclose($stream);
            $result = ['ok' => false, 'error' => 'Fallo EHLO: ' . $ehloResponse, 'provider' => 'smtp'];
            smtp_mailer_log_delivery_event('error', 'EHLO rechazado por SMTP.', $logContext + ['host' => $host, 'port' => $port, 'result' => $result]);
            return $result;
        }

        if ($encryption === 'tls') {
            [$okStartTls, $startTlsResponse] = smtp_mailer_command($stream, 'STARTTLS', [220]);
            if (!$okStartTls) {
                fclose($stream);
                $result = ['ok' => false, 'error' => 'El servidor no aceptó STARTTLS: ' . $startTlsResponse, 'provider' => 'smtp'];
                smtp_mailer_log_delivery_event('error', 'STARTTLS rechazado por SMTP.', $logContext + ['host' => $host, 'port' => $port, 'result' => $result]);
                return $result;
            }
            $cryptoEnabled = @stream_socket_enable_crypto($stream, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
            if ($cryptoEnabled !== true) {
                fclose($stream);
                $result = ['ok' => false, 'error' => 'No se pudo establecer canal TLS con el servidor SMTP.', 'provider' => 'smtp'];
                smtp_mailer_log_delivery_event('error', 'No se pudo abrir canal TLS SMTP.', $logContext + ['host' => $host, 'port' => $port, 'result' => $result]);
                return $result;
            }
            [$okEhloTls, $ehloTlsResponse] = smtp_mailer_command($stream, 'EHLO nexgestion.local', [250]);
            if (!$okEhloTls) {
                fclose($stream);
                $result = ['ok' => false, 'error' => 'Fallo EHLO tras STARTTLS: ' . $ehloTlsResponse, 'provider' => 'smtp'];
                smtp_mailer_log_delivery_event('error', 'EHLO tras STARTTLS rechazado.', $logContext + ['host' => $host, 'port' => $port, 'result' => $result]);
                return $result;
            }
        }

        if ($username !== '') {
            [$okAuth, $authResponse] = smtp_mailer_command($stream, 'AUTH LOGIN', [334]);
            if (!$okAuth) {
                fclose($stream);
                $result = ['ok' => false, 'error' => 'El servidor no aceptó AUTH LOGIN: ' . $authResponse, 'provider' => 'smtp'];
                smtp_mailer_log_delivery_event('error', 'AUTH LOGIN rechazado.', $logContext + ['host' => $host, 'port' => $port, 'result' => $result]);
                return $result;
            }
            [$okUser, $userResponse] = smtp_mailer_command($stream, base64_encode($username), [334]);
            if (!$okUser) {
                fclose($stream);
                $result = ['ok' => false, 'error' => 'Usuario SMTP rechazado: ' . $userResponse, 'provider' => 'smtp'];
                smtp_mailer_log_delivery_event('error', 'Usuario SMTP rechazado.', $logContext + ['host' => $host, 'port' => $port, 'username' => $username, 'result' => $result]);
                return $result;
            }
            [$okPass, $passResponse] = smtp_mailer_command($stream, base64_encode($password), [235]);
            if (!$okPass) {
                fclose($stream);
                $result = ['ok' => false, 'error' => 'Contraseña SMTP rechazada: ' . $passResponse, 'provider' => 'smtp'];
                smtp_mailer_log_delivery_event('error', 'Contraseña SMTP rechazada.', $logContext + ['host' => $host, 'port' => $port, 'username' => $username, 'result' => $result]);
                return $result;
            }
        }

        [$okMailFrom, $mailFromResponse] = smtp_mailer_command($stream, 'MAIL FROM:<' . $fromEmail . '>', [250]);
        if (!$okMailFrom) {
            fclose($stream);
            $result = ['ok' => false, 'error' => 'MAIL FROM rechazado: ' . $mailFromResponse, 'provider' => 'smtp'];
            smtp_mailer_log_delivery_event('error', 'MAIL FROM rechazado.', $logContext + ['from_email' => $fromEmail, 'result' => $result]);
            return $result;
        }

        [$okRcpt, $rcptResponse] = smtp_mailer_command($stream, 'RCPT TO:<' . $toEmail . '>', [250, 251]);
        if (!$okRcpt) {
            fclose($stream);
            $result = ['ok' => false, 'error' => 'RCPT TO rechazado: ' . $rcptResponse, 'provider' => 'smtp'];
            smtp_mailer_log_delivery_event('error', 'RCPT TO rechazado.', $logContext + ['result' => $result]);
            return $result;
        }

        [$okData, $dataResponse] = smtp_mailer_command($stream, 'DATA', [354]);
        if (!$okData) {
            fclose($stream);
            $result = ['ok' => false, 'error' => 'DATA rechazado: ' . $dataResponse, 'provider' => 'smtp'];
            smtp_mailer_log_delivery_event('error', 'DATA rechazado por SMTP.', $logContext + ['result' => $result]);
            return $result;
        }

        $toLabel = trim((string) $toName);
        $fromLabel = smtp_mailer_encode_header($fromName);
        $subjectLabel = smtp_mailer_encode_header($subject);
        $toHeader = $toLabel !== ''
            ? (smtp_mailer_encode_header($toLabel) . ' <' . $toEmail . '>')
            : ('<' . $toEmail . '>');
        $fromHeader = $fromLabel . ' <' . $fromEmail . '>';

        $attachments = is_array($options['attachments'] ?? null) ? $options['attachments'] : [];
        $attachmentParts = [];
        foreach ($attachments as $attachment) {
            if (!is_array($attachment)) {
                continue;
            }
            $path = trim((string) ($attachment['path'] ?? ''));
            if ($path === '' || !is_file($path) || !is_readable($path)) {
                continue;
            }
            $name = trim((string) ($attachment['name'] ?? basename($path)));
            if ($name === '') {
                $name = 'adjunto.bin';
            }
            $mime = trim((string) ($attachment['mime'] ?? 'application/octet-stream'));
            $content = file_get_contents($path);
            if (!is_string($content)) {
                continue;
            }
            $attachmentParts[] = [
                'name' => smtp_mailer_encode_header($name),
                'mime' => $mime,
                'payload' => chunk_split(base64_encode($content)),
            ];
        }

        $lines = [];
        $lines[] = 'From: ' . $fromHeader;
        $lines[] = 'To: ' . $toHeader;
        $lines[] = 'Subject: ' . $subjectLabel;
        $lines[] = 'Date: ' . date(DATE_RFC2822);
        $lines[] = 'Message-ID: ' . $messageId;
        $lines[] = 'MIME-Version: 1.0';
        foreach ($customHeaders as $headerName => $headerValue) {
            $headerName = trim((string) $headerName);
            $headerValue = trim((string) $headerValue);
            if ($headerName === '' || $headerValue === '' || preg_match('/[\r\n]/', $headerName . $headerValue)) {
                continue;
            }
            $lines[] = $headerName . ': ' . $headerValue;
        }

        $normalizedText = str_replace(["\r\n", "\r"], "\n", $textBody);
        $normalizedText = str_replace("\n", "\r\n", trim($normalizedText));
        $hasHtml = $htmlBody !== null && trim($htmlBody) !== '';
        if (!empty($attachmentParts)) {
            $mixedBoundary = 'nexg_mixed_' . bin2hex(random_bytes(8));
            $lines[] = 'Content-Type: multipart/mixed; boundary="' . $mixedBoundary . '"';
            $message = implode("\r\n", $lines) . "\r\n\r\n";

            if ($hasHtml) {
                $altBoundary = 'nexg_alt_' . bin2hex(random_bytes(8));
                $normalizedHtml = str_replace(["\r\n", "\r"], "\n", (string) $htmlBody);
                $normalizedHtml = str_replace("\n", "\r\n", trim($normalizedHtml));

                $message .= '--' . $mixedBoundary . "\r\n";
                $message .= 'Content-Type: multipart/alternative; boundary="' . $altBoundary . '"' . "\r\n\r\n";
                $message .= '--' . $altBoundary . "\r\n";
                $message .= "Content-Type: text/plain; charset=UTF-8\r\n";
                $message .= "Content-Transfer-Encoding: 8bit\r\n\r\n";
                $message .= $normalizedText . "\r\n";
                $message .= '--' . $altBoundary . "\r\n";
                $message .= "Content-Type: text/html; charset=UTF-8\r\n";
                $message .= "Content-Transfer-Encoding: 8bit\r\n\r\n";
                $message .= $normalizedHtml . "\r\n";
                $message .= '--' . $altBoundary . "--\r\n";
            } else {
                $message .= '--' . $mixedBoundary . "\r\n";
                $message .= "Content-Type: text/plain; charset=UTF-8\r\n";
                $message .= "Content-Transfer-Encoding: 8bit\r\n\r\n";
                $message .= $normalizedText . "\r\n";
            }

            foreach ($attachmentParts as $attachmentPart) {
                $message .= '--' . $mixedBoundary . "\r\n";
                $message .= 'Content-Type: ' . $attachmentPart['mime'] . '; name="' . $attachmentPart['name'] . '"' . "\r\n";
                $message .= "Content-Transfer-Encoding: base64\r\n";
                $message .= 'Content-Disposition: attachment; filename="' . $attachmentPart['name'] . '"' . "\r\n\r\n";
                $message .= $attachmentPart['payload'] . "\r\n";
            }
            $message .= '--' . $mixedBoundary . "--\r\n";
        } elseif ($hasHtml) {
            $boundary = 'nexg_' . bin2hex(random_bytes(8));
            $normalizedHtml = str_replace(["\r\n", "\r"], "\n", $htmlBody);
            $normalizedHtml = str_replace("\n", "\r\n", trim($normalizedHtml));

            $lines[] = 'Content-Type: multipart/alternative; boundary="' . $boundary . '"';
            $message = implode("\r\n", $lines) . "\r\n\r\n";
            $message .= '--' . $boundary . "\r\n";
            $message .= "Content-Type: text/plain; charset=UTF-8\r\n";
            $message .= "Content-Transfer-Encoding: 8bit\r\n\r\n";
            $message .= $normalizedText . "\r\n";
            $message .= '--' . $boundary . "\r\n";
            $message .= "Content-Type: text/html; charset=UTF-8\r\n";
            $message .= "Content-Transfer-Encoding: 8bit\r\n\r\n";
            $message .= $normalizedHtml . "\r\n";
            $message .= '--' . $boundary . "--\r\n";
        } else {
            $lines[] = 'Content-Type: text/plain; charset=UTF-8';
            $lines[] = 'Content-Transfer-Encoding: 8bit';
            $message = implode("\r\n", $lines) . "\r\n\r\n" . $normalizedText . "\r\n";
        }

        $message = preg_replace('/^\./m', '..', $message) ?? $message;
        fwrite($stream, $message . ".\r\n");
        [$finalCode, $finalResponse] = smtp_mailer_read_response($stream);
        if ($finalCode !== 250) {
            fclose($stream);
            $result = [
                'ok' => false,
                'error' => 'El servidor no confirmó el envío: ' . $finalResponse,
                'provider' => 'smtp',
                'provider_message_id' => $messageId,
                'provider_trace_summary' => 'SMTP respondió ' . $finalCode . ' al cerrar DATA.',
                'provider_response_data' => [
                    'host' => $host,
                    'port' => $port,
                    'encryption' => $encryption,
                    'response' => $finalResponse,
                ],
            ];
            smtp_mailer_log_delivery_event('error', 'SMTP no confirmó entrega tras DATA.', $logContext + ['host' => $host, 'port' => $port, 'result' => $result]);
            return $result;
        }

        @smtp_mailer_command($stream, 'QUIT', [221, 250]);
        fclose($stream);
        $result = [
            'ok' => true,
            'error' => null,
            'provider' => 'smtp',
            'message_id' => $messageId,
            'provider_message_id' => $messageId,
            'provider_trace_summary' => 'SMTP aceptó el mensaje para entrega.',
            'provider_response_data' => [
                'host' => $host,
                'port' => $port,
                'encryption' => $encryption,
                'response' => $finalResponse,
            ],
        ];
        smtp_mailer_log_delivery_event('info', 'SMTP aceptó el mensaje para entrega.', $logContext + ['message_id' => $messageId, 'host' => $host, 'port' => $port]);
        return $result;
    } catch (Throwable $e) {
        if (is_resource($stream)) {
            fclose($stream);
        }
        $result = ['ok' => false, 'error' => 'Error SMTP: ' . $e->getMessage(), 'provider' => 'smtp'];
        smtp_mailer_log_delivery_event('error', 'Excepción no controlada en smtp_mailer_send.', $logContext + ['host' => $host, 'port' => $port, 'result' => $result]);
        return $result;
    }
}

/**
 * Transporte síncrono para comunicaciones operativas del CRM.
 *
 * Conserva la firma histórica de la cola para que los emisores transaccionales
 * puedan migrar sin conservar workers, cron ni estados intermedios. Los
 * argumentos de retraso/cola/reintentos se ignoran deliberadamente: solo las
 * campañas disponen de su propio motor diferido.
 */
function smtp_mailer_transactional_send(
    PDO $pdo,
    string $toEmail,
    string $subject,
    string $textBody,
    ?string $htmlBody = null,
    ?string $toName = null,
    ?array $options = null,
    int $delaySeconds = 0,
    string $queue = 'email',
    int $maxAttempts = 1
): array {
    if ($delaySeconds > 0 || $queue !== 'email' || $maxAttempts !== 1) {
        smtp_mailer_log_delivery_event('info', 'Parámetros de cola ignorados en correo transaccional directo.', [
            'to_email' => strtolower(trim($toEmail)),
            'delay_seconds' => $delaySeconds,
            'queue' => $queue,
            'max_attempts' => $maxAttempts,
        ]);
    }

    return smtp_mailer_send($pdo, $toEmail, $subject, $textBody, $htmlBody, $toName, $options);
}
