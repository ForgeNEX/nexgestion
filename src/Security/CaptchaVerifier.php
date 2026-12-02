<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

namespace App\Security;

use PDO;

final class CaptchaVerifier
{
    public const PROVIDER_NONE = 'none';
    public const PROVIDER_TURNSTILE = 'turnstile';

    public static function resolveConfig(PDO $pdo): array
    {
        $settings = self::readSettings($pdo, [
            'captcha_provider',
            'captcha_site_key',
            'captcha_secret_key',
            'captcha_enforced_staff',
            'captcha_enforced_portal',
        ]);

        $provider = strtolower(trim((string) ($settings['captcha_provider'] ?? '')));
        if ($provider === '') {
            $provider = strtolower(trim((string) app_env('CAPTCHA_PROVIDER', self::PROVIDER_NONE)));
        }

        $siteKey = trim((string) ($settings['captcha_site_key'] ?? ''));
        if ($siteKey === '') {
            $siteKey = trim((string) app_env('CAPTCHA_SITE_KEY', ''));
        }

        $secretKey = trim((string) ($settings['captcha_secret_key'] ?? ''));
        $secretKey = app_secret_decrypt_string($secretKey);
        if ($secretKey === '') {
            $secretKey = trim((string) app_env('CAPTCHA_SECRET_KEY', ''));
        }

        $staffEnforced = self::toBoolOrNull($settings['captcha_enforced_staff'] ?? null);
        if ($staffEnforced === null) {
            $staffEnforced = self::toBool((string) app_env('CAPTCHA_ENFORCED_STAFF', '0'));
        }

        $portalEnforced = self::toBoolOrNull($settings['captcha_enforced_portal'] ?? null);
        if ($portalEnforced === null) {
            $portalEnforced = self::toBool((string) app_env('CAPTCHA_ENFORCED_PORTAL', '0'));
        }

        $isTurnstileReady = ($provider === self::PROVIDER_TURNSTILE) && $siteKey !== '' && $secretKey !== '';

        return [
            'provider' => $provider,
            'site_key' => $siteKey,
            'secret_key' => $secretKey,
            'enforced_staff' => $staffEnforced,
            'enforced_portal' => $portalEnforced,
            'is_turnstile_ready' => $isTurnstileReady,
        ];
    }

    public static function shouldEnforce(array $config, string $area): bool
    {
        if (($config['provider'] ?? self::PROVIDER_NONE) !== self::PROVIDER_TURNSTILE) {
            return false;
        }
        if (!(bool) ($config['is_turnstile_ready'] ?? false)) {
            return false;
        }
        if ($area === 'staff') {
            return (bool) ($config['enforced_staff'] ?? false);
        }
        if ($area === 'portal') {
            return (bool) ($config['enforced_portal'] ?? false);
        }
        return false;
    }

    public static function renderWidget(array $config): string
    {
        if (($config['provider'] ?? self::PROVIDER_NONE) !== self::PROVIDER_TURNSTILE) {
            return '';
        }
        $siteKey = trim((string) ($config['site_key'] ?? ''));
        if ($siteKey === '') {
            return '';
        }

        return '<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>'
            . '<div class="cf-turnstile" data-sitekey="' . htmlspecialchars($siteKey, ENT_QUOTES, 'UTF-8') . '"></div>';
    }

    public static function verifyTurnstile(array $config, string $token, string $remoteIp = ''): array
    {
        $secret = trim((string) ($config['secret_key'] ?? ''));
        if ($secret === '') {
            return ['ok' => false, 'error' => 'Captcha no configurado.'];
        }
        if (trim($token) === '') {
            return ['ok' => false, 'error' => 'Captcha requerido.'];
        }

        $postFields = http_build_query([
            'secret' => $secret,
            'response' => $token,
            'remoteip' => $remoteIp !== '' ? $remoteIp : null,
        ]);

        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/x-www-form-urlencoded\r\n"
                    . 'Content-Length: ' . strlen($postFields) . "\r\n",
                'content' => $postFields,
                'timeout' => 8,
            ],
        ]);
        $raw = @file_get_contents('https://challenges.cloudflare.com/turnstile/v0/siteverify', false, $context);
        if (!is_string($raw) || $raw === '') {
            return ['ok' => false, 'error' => 'No se pudo validar captcha.'];
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return ['ok' => false, 'error' => 'Respuesta inválida de captcha.'];
        }
        if (!((bool) ($decoded['success'] ?? false))) {
            return ['ok' => false, 'error' => 'Captcha inválido.'];
        }

        return ['ok' => true, 'error' => null];
    }

    public static function clientIp(): string
    {
        $candidates = [
            (string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ''),
            (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''),
            (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
        ];
        foreach ($candidates as $raw) {
            $raw = trim($raw);
            if ($raw === '') {
                continue;
            }
            $ip = trim(explode(',', $raw)[0] ?? '');
            if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP)) {
                return $ip;
            }
        }
        return '';
    }

    private static function readSettings(PDO $pdo, array $keys): array
    {
        if (empty($keys)) {
            return [];
        }
        $params = [];
        foreach ($keys as $idx => $key) {
            $params[':k' . $idx] = $key;
        }
        $sql = 'SELECT `key`, `value` FROM settings WHERE `key` IN (' . implode(', ', array_keys($params)) . ')';
        try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $out = [];
            foreach ($rows as $row) {
                $k = (string) ($row['key'] ?? '');
                if ($k !== '') {
                    $out[$k] = (string) ($row['value'] ?? '');
                }
            }
            return $out;
        } catch (\Throwable $e) {
            return [];
        }
    }

    private static function toBool(string $value): bool
    {
        $norm = strtolower(trim($value));
        return in_array($norm, ['1', 'true', 'yes', 'on'], true);
    }

    private static function toBoolOrNull($value): ?bool
    {
        if ($value === null) {
            return null;
        }
        $raw = strtolower(trim((string) $value));
        if ($raw === '') {
            return null;
        }
        return in_array($raw, ['1', 'true', 'yes', 'on'], true);
    }
}
